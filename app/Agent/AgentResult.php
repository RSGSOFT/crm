<?php

declare(strict_types=1);

namespace App\Agent;

use App\Llm\Data\LlmUsage;

final readonly class AgentResult
{
    /**
     * @param  list<int>  $toolCallIds  ids of the tool_calls rows written during this run
     */
    public function __construct(
        public string $text,
        public string $model,
        public string $stopReason,
        public int $steps,
        public LlmUsage $usage,
        public int $latencyMs,
        public array $toolCallIds = [],
        public ?int $promptVersionId = null,
    ) {}
}
