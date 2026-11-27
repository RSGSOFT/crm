<?php

declare(strict_types=1);

namespace App\Enums;

enum ConversationSource: string
{
    /** Real people in a real channel. */
    case Live = 'live';

    /** A test chat opened by a person who teaches the bot. */
    case Test = 'test';

    /** An automatic evaluation run. */
    case Eval = 'eval';

    /**
     * Test and eval conversations must not cause real actions (leads, messages to operators, files).
     */
    public function isSandbox(): bool
    {
        return $this !== self::Live;
    }
}
