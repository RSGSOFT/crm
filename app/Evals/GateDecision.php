<?php

declare(strict_types=1);

namespace App\Evals;

use App\Models\EvalRun;

/**
 * Whether the draft of a bot may go live, and if not, why.
 */
final readonly class GateDecision
{
    /**
     * @param  list<string>  $reasons  why publishing is blocked; empty when allowed
     * @param  EvalRun|null  $run  the check the decision rests on
     */
    public function __construct(
        public bool $allowed,
        public array $reasons = [],
        public ?EvalRun $run = null,
    ) {}
}
