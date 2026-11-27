<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Llm\Claude\ClaudeDriver;
use App\Llm\Data\LlmMessage;
use App\Llm\Data\LlmRequest;
use App\Llm\Data\SystemBlock;
use App\Llm\Data\ToolDefinition;
use App\Llm\Exceptions\LlmRequestException;
use App\Llm\Exceptions\LlmUnavailableException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use Tests\Support\FakesBotProviders;
use Tests\TestCase;

class ClaudeDriverTest extends TestCase
{
    use FakesBotProviders;

    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
        config(['bots.llm.claude.api_key' => 'sk-test']);
    }

    public function test_it_posts_to_the_messages_endpoint_and_reads_the_reply(): void
    {
        $this->fakeProviders([$this->claudeText('Привет!')]);

        $response = (new ClaudeDriver)->chat($this->request());

        $this->assertSame('Привет!', $response->text());
        $this->assertSame('end_turn', $response->stopReason);
        $this->assertSame(120, $response->usage->inputTokens);
        $this->assertSame(80, $response->usage->cacheReadTokens);

        Http::assertSent(fn ($request): bool => $request->url() === 'https://api.anthropic.com/v1/messages'
            && $request->method() === 'POST'
            && $request->hasHeader('x-api-key', 'sk-test')
            && $request->hasHeader('anthropic-version', '2023-06-01')
            && $request['output_config'] === ['effort' => 'low']);
    }

    public function test_it_asks_for_a_refusal_fallback_only_on_models_that_support_it(): void
    {
        $this->fakeProviders([$this->claudeText('a'), $this->claudeText('b')]);

        (new ClaudeDriver)->chat($this->request('claude-opus-5-5'));
        (new ClaudeDriver)->chat($this->request('claude-haiku-5-5'));

        [$opus, $haiku] = $this->claudeRequests();
        $this->assertSame('default', $opus['fallbacks']);
        $this->assertArrayNotHasKey('fallbacks', $haiku);

        Http::assertSent(fn ($request): bool => $request['model'] === 'claude-opus-5-5'
            && $request->hasHeader('anthropic-beta', 'server-side-fallback-2026-07-01'));
        Http::assertSent(fn ($request): bool => $request['model'] === 'claude-haiku-5-5'
            && ! $request->hasHeader('anthropic-beta'));
    }

    public function test_empty_tool_inputs_and_schemas_are_sent_as_json_objects(): void
    {
        $this->fakeProviders([$this->claudeText('ok')]);

        (new ClaudeDriver)->chat(new LlmRequest(
            model: 'claude-opus-5-5',
            system: [new SystemBlock('rules', cacheBreakpoint: true)],
            messages: [
                LlmMessage::user('ping'),
                LlmMessage::assistant([['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'ping', 'input' => []]]),
                LlmMessage::user([['type' => 'tool_result', 'tool_use_id' => 'toolu_1', 'content' => 'pong']]),
            ],
            tools: [new ToolDefinition('ping', 'Ping the service.', ['type' => 'object', 'properties' => []])],
        ));

        $body = Http::recorded()->first()[0]->body();
        $this->assertStringContainsString('"input":{}', $body);
        $this->assertStringContainsString('"properties":{}', $body);
    }

    public function test_it_retries_once_after_two_seconds_on_429_and_529(): void
    {
        $this->fakeProviders([
            Http::response($this->claudeError('rate_limit_error'), 429),
            $this->claudeText('Со второй попытки'),
        ]);

        $response = (new ClaudeDriver)->chat($this->request());

        $this->assertSame('Со второй попытки', $response->text());
        $this->assertCount(2, $this->claudeRequests());
        Sleep::assertSequence([Sleep::for(2000)->milliseconds()]);
    }

    public function test_a_second_overload_is_reported_as_unavailable(): void
    {
        $this->fakeProviders(array_fill(0, 2, Http::response($this->claudeError('overloaded_error', 'Overloaded'), 529)));

        try {
            (new ClaudeDriver)->chat($this->request());
            $this->fail('Expected LlmUnavailableException.');
        } catch (LlmUnavailableException $exception) {
            $this->assertSame(529, $exception->status);
            $this->assertStringContainsString('overloaded_error', $exception->getMessage());
            $this->assertStringContainsString('req_test', $exception->getMessage());
            $this->assertCount(2, $this->claudeRequests());
        }
    }

    public function test_a_server_error_is_unavailable_without_a_retry(): void
    {
        $this->fakeProviders([Http::response($this->claudeError('api_error'), 500)]);

        try {
            (new ClaudeDriver)->chat($this->request());
            $this->fail('Expected LlmUnavailableException.');
        } catch (LlmUnavailableException) {
            $this->assertCount(1, $this->claudeRequests());
            Sleep::assertNeverSlept();
        }
    }

    public function test_a_bad_request_is_not_retried(): void
    {
        $this->fakeProviders([Http::response($this->claudeError('invalid_request_error', 'max_tokens: too large'), 400)]);

        try {
            (new ClaudeDriver)->chat($this->request());
            $this->fail('Expected LlmRequestException.');
        } catch (LlmRequestException $exception) {
            $this->assertSame(400, $exception->status);
            $this->assertStringContainsString('max_tokens: too large', $exception->getMessage());
            $this->assertCount(1, $this->claudeRequests());
        }
    }

    public function test_a_timeout_is_reported_as_unavailable(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out'));

        $this->expectException(LlmUnavailableException::class);

        (new ClaudeDriver)->chat($this->request());
    }

    private function request(string $model = 'claude-opus-5-5'): LlmRequest
    {
        return new LlmRequest(
            model: $model,
            system: [new SystemBlock('You are a test assistant.', cacheBreakpoint: true)],
            messages: [LlmMessage::user('Привет')],
        );
    }
}
