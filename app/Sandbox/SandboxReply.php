<?php

declare(strict_types=1);

namespace App\Sandbox;

use App\Llm\Data\LlmUsage;
use App\Models\ToolCall;

/**
 * What a bot answered in a test or check conversation.
 */
final readonly class SandboxReply
{
    /**
     * @param  list<ToolCall>  $toolCalls
     */
    public function __construct(
        public string $text,
        public ?string $error = null,
        public array $toolCalls = [],
        public ?LlmUsage $usage = null,
        public int $latencyMs = 0,
        public ?string $model = null,
    ) {}

    public function failed(): bool
    {
        return $this->error !== null;
    }

    /**
     * @return list<string>
     */
    public function toolNames(): array
    {
        return array_values(array_unique(array_map(static fn (ToolCall $call): string => (string) $call->name, $this->toolCalls)));
    }
}
