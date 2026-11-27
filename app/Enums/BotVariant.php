<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Which state of a bot answers: what customers get, or what is being edited.
 */
enum BotVariant: string
{
    /** The published prompt and the published knowledge. */
    case Live = 'live';

    /** The draft prompt and the draft knowledge. Only for test and check conversations. */
    case Draft = 'draft';

    public function label(): string
    {
        return match ($this) {
            self::Live => __('Live bot'),
            self::Draft => __('Draft'),
        };
    }
}
