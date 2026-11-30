<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What a chat is for. Tickets open only in client chats.
 */
enum ChatPurpose: string
{
    /** A group nobody has sorted yet: messages are recorded, nothing else happens until an admin says what it is for. */
    case New = 'new';

    /** A client's group, or a client writing to the bot in private. */
    case Client = 'client';

    /** Our operators' group: the bot tells it when a person must take over. */
    case Operators = 'operators';

    /** The teaching group: the bot brings questions there and our employees answer them. */
    case Teaching = 'teaching';

    /** The management group that receives reports. */
    case Management = 'management';

    /** Our accounting group: colleagues ask the accountant for documents there, and the bot keeps the tasks. */
    case Accounting = 'accounting';

    /** Any other chat of our own team. */
    case Internal = 'internal';

    public function label(): string
    {
        return match ($this) {
            self::New => __('New, not sorted'),
            self::Client => __('Client chat'),
            self::Operators => __('Operators\' group'),
            self::Teaching => __('Teaching group'),
            self::Management => __('Management group (reports)'),
            self::Accounting => __('Accounting group (tasks for the accountant)'),
            self::Internal => __('Our internal chat'),
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $purpose) {
            $options[$purpose->value] = $purpose->label();
        }

        return $options;
    }
}
