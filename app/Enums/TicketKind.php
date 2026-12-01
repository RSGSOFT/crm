<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What a ticket is about: a problem in a system the client has, or an order of goods or services.
 */
enum TicketKind: string
{
    case Problem = 'problem';
    case Order = 'order';

    public function label(): string
    {
        return match ($this) {
            self::Problem => __('Problem'),
            self::Order => __('Order'),
        };
    }
}
