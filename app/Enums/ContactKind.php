<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Who a person in a chat is, from the point of view of the workspace.
 */
enum ContactKind: string
{
    case Unknown = 'unknown';

    /** Our own employee. */
    case Staff = 'staff';

    /** An employee of the client. */
    case Client = 'client';

    public function label(): string
    {
        return match ($this) {
            self::Unknown => __('Not set'),
            self::Staff => __('Our employee'),
            self::Client => __('Client\'s employee'),
        };
    }
}
