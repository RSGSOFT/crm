<?php

declare(strict_types=1);

namespace App\Agent;

/**
 * Wall-clock time allowed for one answer, across all LLM and tool steps.
 */
final class AgentBudget
{
    private function __construct(
        private readonly float $startedAt,
        private readonly float $totalSeconds,
    ) {}

    public static function start(?float $totalSeconds = null): self
    {
        return new self(microtime(true), $totalSeconds ?? (float) config('bots.agent.total_budget'));
    }

    public function remainingSeconds(): float
    {
        return max(0.0, $this->totalSeconds - (microtime(true) - $this->startedAt));
    }

    public function allowsAnotherStep(): bool
    {
        return $this->remainingSeconds() >= (float) config('bots.agent.min_step_seconds');
    }

    /**
     * Timeout for the next LLM call: the configured one, cut to what is left.
     */
    public function nextCallTimeout(): int
    {
        return max(1, min((int) config('bots.llm.claude.timeout'), (int) floor($this->remainingSeconds())));
    }
}
