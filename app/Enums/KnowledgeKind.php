<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What a knowledge document is: general knowledge, what a product is, or how a problem is solved.
 */
enum KnowledgeKind: string
{
    case General = 'general';
    case Product = 'product';
    case Solution = 'solution';

    public function label(): string
    {
        return match ($this) {
            self::General => __('General knowledge'),
            self::Product => __('About a product'),
            self::Solution => __('Solution of a problem'),
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $kind) {
            $options[$kind->value] = $kind->label();
        }

        return $options;
    }
}
