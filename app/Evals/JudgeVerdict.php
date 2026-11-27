<?php

declare(strict_types=1);

namespace App\Evals;

use App\Llm\Data\LlmUsage;

final readonly class JudgeVerdict
{
    public function __construct(
        public bool $passed,
        public string $reason,
        public LlmUsage $usage,
    ) {}
}
