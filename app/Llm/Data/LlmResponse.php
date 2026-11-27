<?php

declare(strict_types=1);

namespace App\Llm\Data;

final readonly class LlmResponse
{
    public const string STOP_END_TURN = 'end_turn';

    public const string STOP_TOOL_USE = 'tool_use';

    public const string STOP_MAX_TOKENS = 'max_tokens';

    public const string STOP_PAUSE_TURN = 'pause_turn';

    public const string STOP_REFUSAL = 'refusal';

    /**
     * @param  list<array<string, mixed>>  $content  provider content blocks, exactly as received
     */
    public function __construct(
        public array $content,
        public string $stopReason,
        public string $model,
        public LlmUsage $usage,
        public int $latencyMs,
    ) {}

    public function text(): string
    {
        $parts = [];

        foreach ($this->content as $block) {
            if (($block['type'] ?? null) === 'text') {
                $parts[] = (string) ($block['text'] ?? '');
            }
        }

        return trim(implode("\n", $parts));
    }

    /**
     * @return list<ToolUse>
     */
    public function toolUses(): array
    {
        $toolUses = [];

        foreach ($this->content as $block) {
            if (($block['type'] ?? null) === 'tool_use') {
                $toolUses[] = new ToolUse((string) $block['id'], (string) $block['name'], (array) ($block['input'] ?? []));
            }
        }

        return $toolUses;
    }

    public function wantsTools(): bool
    {
        return $this->stopReason === self::STOP_TOOL_USE && $this->toolUses() !== [];
    }
}
