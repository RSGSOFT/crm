<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Whether the bot answers people by itself.
 */
enum BotMode: string
{
    /** The bot answers. */
    case Answering = 'answering';

    /** The bot records everything, answers no client by itself and passes private questions to the teachers. */
    case Learning = 'learning';

    public function label(): string
    {
        return match ($this) {
            self::Answering => __('Answers people by itself'),
            self::Learning => __('Learning: records, and passes questions to the teachers'),
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $mode) {
            $options[$mode->value] = $mode->label();
        }

        return $options;
    }
}
