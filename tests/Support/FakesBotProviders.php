<?php

declare(strict_types=1);

namespace Tests\Support;

use App\Channels\Telegram\TelegramChannel;
use App\Models\Bot;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;

trait FakesBotProviders
{
    /**
     * Fake Telegram (always ok) and Claude (the given responses, in order).
     *
     * @param  list<array<string, mixed>|PromiseInterface>  $claudeResponses
     */
    protected function fakeProviders(array $claudeResponses = []): void
    {
        $sequence = Http::sequence();

        foreach ($claudeResponses as $response) {
            is_array($response) ? $sequence->push($response) : $sequence->pushResponse($response);
        }

        Http::fake([
            'api.anthropic.com/*' => $sequence,
            // One answer that satisfies every Bot API method the platform calls.
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => [
                'message_id' => 9001,
                'username' => 'test_bot',
                'file_path' => 'photos/file_1.jpg',
                'document' => ['file_id' => 'TG-DOC-1'],
            ]]),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    protected function claudeText(string $text, string $stopReason = 'end_turn'): array
    {
        return [
            'id' => 'msg_test',
            'type' => 'message',
            'role' => 'assistant',
            'model' => 'claude-opus-5-5',
            'content' => [['type' => 'text', 'text' => $text]],
            'stop_reason' => $stopReason,
            'usage' => ['input_tokens' => 120, 'output_tokens' => 30, 'cache_read_input_tokens' => 80, 'cache_creation_input_tokens' => 0],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    protected function claudeToolUse(string $name, array $input, string $id = 'toolu_1'): array
    {
        return [
            'id' => 'msg_tool',
            'type' => 'message',
            'role' => 'assistant',
            'model' => 'claude-opus-5-5',
            'content' => [
                ['type' => 'thinking', 'thinking' => '', 'signature' => 'sig'],
                ['type' => 'tool_use', 'id' => $id, 'name' => $name, 'input' => $input],
            ],
            'stop_reason' => 'tool_use',
            'usage' => ['input_tokens' => 100, 'output_tokens' => 20],
        ];
    }

    /**
     * @return array<string, mixed>
     */
    protected function claudeError(string $type, string $message = 'error'): array
    {
        return ['type' => 'error', 'error' => ['type' => $type, 'message' => $message], 'request_id' => 'req_test'];
    }

    /**
     * @param  array<string, mixed>  $overrides  merged into the Telegram "message" object
     * @return array<string, mixed>
     */
    protected function telegramUpdate(string $text, int $updateId = 1001, array $overrides = []): array
    {
        return [
            'update_id' => $updateId,
            'message' => array_replace_recursive([
                'message_id' => $updateId + 5000,
                'date' => 1795000000,
                'text' => $text,
                'from' => ['id' => 777, 'is_bot' => false, 'first_name' => 'Aziz', 'last_name' => 'Karimov', 'username' => 'aziz', 'language_code' => 'ru'],
                'chat' => ['id' => 777, 'type' => 'private'],
            ], $overrides),
        ];
    }

    /**
     * @param  array<string, mixed>  $update
     */
    protected function postUpdate(Bot $bot, array $update, ?string $secret = 'test-secret'): TestResponse
    {
        return $this->postJson('/tg/'.$bot->uuid, $update, $secret === null ? [] : [TelegramChannel::SECRET_HEADER => $secret]);
    }

    /**
     * Bodies of every request sent to Claude, in order.
     *
     * @return list<array<string, mixed>>
     */
    protected function claudeRequests(): array
    {
        return Http::recorded(fn (Request $request): bool => str_contains($request->url(), 'api.anthropic.com'))
            ->map(fn (array $pair): array => $pair[0]->data())
            ->values()
            ->all();
    }

    /**
     * Texts of every message sent to Telegram, in order.
     *
     * @return list<string>
     */
    protected function telegramTexts(): array
    {
        return Http::recorded(fn (Request $request): bool => str_contains($request->url(), '/sendMessage'))
            ->map(fn (array $pair): string => (string) $pair[0]['text'])
            ->values()
            ->all();
    }
}
