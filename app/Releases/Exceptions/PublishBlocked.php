<?php

declare(strict_types=1);

namespace App\Releases\Exceptions;

use App\Evals\GateDecision;
use RuntimeException;

/**
 * The test questions do not allow this draft to go live.
 * It can still be published with a written reason, which is recorded in the release.
 */
final class PublishBlocked extends RuntimeException
{
    public function __construct(public readonly GateDecision $decision)
    {
        parent::__construct('Publishing is blocked: '.implode(' ', $decision->reasons));
    }
}
