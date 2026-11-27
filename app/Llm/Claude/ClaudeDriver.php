<?php

declare(strict_types=1);

namespace App\Llm\Claude;

use App\Llm\Data\LlmMessage;
use App\Llm\Data\LlmRequest;
use App\Llm\Data\LlmResponse;
use App\Llm\Data\LlmUsage;
use App\Llm\Exceptions\LlmRequestException;
use App\Llm\Exceptions\LlmUnavailableException;
use App\Llm\LlmDriver;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Sleep;
use stdClass;

/**
 * Claude Messages API over plain HTTP (no SDK).
 */
final class ClaudeDriver implements LlmDriver
{
    private const array CACHE_CONTROL = ['type' => 'ephemeral'];

    public function chat(LlmRequest $request): LlmResponse
    {
        $body = $this->body($request);
        $retry = (array) config('bots.llm.claude.retry');
        $attemptsLeft = 1 + (int) ($retry['times'] ?? 0);

        while (true) {
            $startedAt = microtime(true);

            try {
                $response = $this->send($request, $body);
            } catch (ConnectionException $exception) {
                throw new LlmUnavailableException('Claude did not answer in time: '.$exception->getMessage());
            }

            $attemptsLeft--;

            if ($response->successful()) {
                return $this->response($response, (int) round((microtime(true) - $startedAt) * 1000));
            }

            $isRetryable = in_array($response->status(), (array) ($retry['statuses'] ?? []), true);

            if ($isRetryable && $attemptsLeft > 0) {
                Sleep::for((int) ($retry['delay_ms'] ?? 0))->milliseconds();

                continue;
            }

            throw $this->exception($response, $isRetryable);
        }
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function send(LlmRequest $request, array $body): Response
    {
        $headers = [
            'x-api-key' => (string) config('bots.llm.claude.api_key'),
            'anthropic-version' => (string) config('bots.llm.claude.version'),
        ];

        if (isset($body['fallbacks'])) {
            $headers['anthropic-beta'] = (string) config('bots.llm.claude.refusal_fallback.beta');
        }

        return Http::withHeaders($headers)
            ->connectTimeout((int) config('bots.llm.claude.connect_timeout'))
            ->timeout($request->timeoutSeconds ?? (int) config('bots.llm.claude.timeout'))
            ->asJson()
            ->post(rtrim((string) config('bots.llm.claude.base_url'), '/').'/v1/messages', $body);
    }

    /**
     * @return array<string, mixed>
     */
    private function body(LlmRequest $request): array
    {
        $caching = (bool) config('bots.llm.claude.prompt_caching');

        $body = [
            'model' => $request->model,
            'max_tokens' => $request->maxTokens ?? (int) config('bots.llm.claude.max_tokens'),
            'messages' => array_map($this->message(...), $request->messages),
        ];

        if ($request->system !== []) {
            $body['system'] = [];

            foreach ($request->system as $block) {
                $entry = ['type' => 'text', 'text' => $block->text];

                if ($caching && $block->cacheBreakpoint) {
                    $entry['cache_control'] = self::CACHE_CONTROL;
                }

                $body['system'][] = $entry;
            }
        }

        if ($request->tools !== []) {
            $body['tools'] = [];

            foreach ($request->tools as $tool) {
                $body['tools'][] = [
                    'name' => $tool->name,
                    'description' => $tool->description,
                    'input_schema' => $this->schema($tool->schema),
                ];
            }

            if ($caching) {
                $body['tools'][count($body['tools']) - 1]['cache_control'] = self::CACHE_CONTROL;
            }
        }

        if (filled(config('bots.llm.claude.effort'))) {
            $body['output_config'] = ['effort' => (string) config('bots.llm.claude.effort')];
        }

        if (in_array($request->model, (array) config('bots.llm.claude.refusal_fallback.models'), true)) {
            $body['fallbacks'] = 'default';
        }

        return $body;
    }

    /**
     * @return array{role: string, content: string|list<array<string, mixed>>}
     */
    private function message(LlmMessage $message): array
    {
        if (is_string($message->content)) {
            return ['role' => $message->role, 'content' => $message->content];
        }

        $blocks = [];

        foreach ($message->content as $block) {
            if (($block['type'] ?? null) === 'tool_use' && ($block['input'] ?? []) === []) {
                $block['input'] = new stdClass;
            }

            $blocks[] = $block;
        }

        return ['role' => $message->role, 'content' => $blocks];
    }

    /**
     * An empty PHP array would be sent as a JSON list; the API requires objects here.
     *
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    private function schema(array $schema): array
    {
        $schema['type'] ??= 'object';

        if (($schema['properties'] ?? []) === []) {
            $schema['properties'] = new stdClass;
        }

        return $schema;
    }

    private function response(Response $response, int $latencyMs): LlmResponse
    {
        $usage = (array) $response->json('usage', []);

        return new LlmResponse(
            content: array_values((array) $response->json('content', [])),
            stopReason: (string) $response->json('stop_reason', LlmResponse::STOP_END_TURN),
            model: (string) $response->json('model', ''),
            usage: new LlmUsage(
                inputTokens: (int) ($usage['input_tokens'] ?? 0),
                outputTokens: (int) ($usage['output_tokens'] ?? 0),
                cacheReadTokens: (int) ($usage['cache_read_input_tokens'] ?? 0),
                cacheWriteTokens: (int) ($usage['cache_creation_input_tokens'] ?? 0),
            ),
            latencyMs: $latencyMs,
        );
    }

    private function exception(Response $response, bool $isRetryable): LlmUnavailableException|LlmRequestException
    {
        $status = $response->status();
        $message = sprintf(
            'Claude API %d %s: %s (request %s)',
            $status,
            (string) $response->json('error.type', 'error'),
            (string) $response->json('error.message', 'no message'),
            (string) ($response->json('request_id') ?? $response->header('request-id')),
        );

        return $isRetryable || $status >= 500
            ? new LlmUnavailableException($message, $status)
            : new LlmRequestException($message, $status);
    }
}
