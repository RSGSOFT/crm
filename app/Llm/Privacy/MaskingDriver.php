<?php

declare(strict_types=1);

namespace App\Llm\Privacy;

use App\Llm\Data\LlmMessage;
use App\Llm\Data\LlmRequest;
use App\Llm\Data\LlmResponse;
use App\Llm\Data\SystemBlock;
use App\Llm\LlmDriver;

/**
 * Stands between the platform and the model: phone numbers and tax numbers are hidden in
 * everything that is sent, and put back in the text and the tool calls that come back.
 * The rest of the platform works with the real values and does not know about it.
 *
 * Blocks of the model's own reasoning and images are passed as they are.
 */
final class MaskingDriver implements LlmDriver
{
    public function __construct(private readonly LlmDriver $inner) {}

    public function chat(LlmRequest $request): LlmResponse
    {
        // One mask per request: every request carries the whole context, so it also learns every number again.
        $mask = new PersonalDataMask;

        $masked = new LlmRequest(
            model: $request->model,
            system: array_map(fn (SystemBlock $block): SystemBlock => new SystemBlock($mask->mask($block->text), $block->cacheBreakpoint), $request->system),
            messages: array_map(fn (LlmMessage $message): LlmMessage => new LlmMessage($message->role, $this->maskContent($mask, $message->content)), $request->messages),
            tools: $request->tools,
            maxTokens: $request->maxTokens,
            timeoutSeconds: $request->timeoutSeconds,
        );

        $response = $this->inner->chat($masked);

        if (! $mask->hidSomething()) {
            return $response;
        }

        return new LlmResponse(
            content: array_map(fn (array $block): array => $this->unmaskBlock($mask, $block), $response->content),
            stopReason: $response->stopReason,
            model: $response->model,
            usage: $response->usage,
            latencyMs: $response->latencyMs,
        );
    }

    /**
     * @param  string|list<array<string, mixed>>|mixed  $content
     * @return string|list<array<string, mixed>>|mixed
     */
    private function maskContent(PersonalDataMask $mask, mixed $content): mixed
    {
        if (! is_string($content) && ! is_array($content)) {
            return $content;
        }

        if (is_string($content)) {
            return $mask->mask($content);
        }

        return array_map(function (mixed $block) use ($mask): mixed {
            if (! is_array($block)) {
                return $block;
            }

            return match ($block['type'] ?? null) {
                'text' => array_replace($block, ['text' => $mask->mask((string) ($block['text'] ?? ''))]),
                // What a tool returned (a found knowledge text, a saved lead): its text, never an image inside it.
                'tool_result' => array_key_exists('content', $block) ? array_replace($block, ['content' => $this->maskContent($mask, $block['content'])]) : $block,
                // What the model asked a tool earlier in this answer.
                'tool_use' => array_key_exists('input', $block) ? array_replace($block, ['input' => $mask->maskDeep($block['input'])]) : $block,
                default => $block,
            };
        }, $content);
    }

    /**
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>
     */
    private function unmaskBlock(PersonalDataMask $mask, array $block): array
    {
        return match ($block['type'] ?? null) {
            'text' => array_replace($block, ['text' => $mask->unmask((string) ($block['text'] ?? ''))]),
            'tool_use' => array_key_exists('input', $block) ? array_replace($block, ['input' => $mask->unmaskDeep($block['input'])]) : $block,
            default => $block,
        };
    }
}
