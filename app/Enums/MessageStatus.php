<?php

declare(strict_types=1);

namespace App\Enums;

enum MessageStatus: string
{
    /** Incoming, waiting for the agent. */
    case Pending = 'pending';

    /** Incoming, the agent is working on it now. */
    case Processing = 'processing';

    /** Incoming, a reply was sent. */
    case Answered = 'answered';

    /** Incoming, gave up after the allowed attempts. */
    case Failed = 'failed';

    /** Incoming, kept for context only (group chatter, human hand-off). */
    case Skipped = 'skipped';

    /** Outgoing, delivered to the channel. */
    case Sent = 'sent';
}
