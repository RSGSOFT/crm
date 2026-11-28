<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What a company is to us. Tickets open by themselves only for clients;
 * with the others we talk about orders and supplies, and a ticket is made by hand.
 */
enum CompanyType: string
{
    /** Buys from us and gets our service. */
    case Client = 'client';

    /** We discuss orders with each other. */
    case Partner = 'partner';

    /** We buy from them. */
    case Supplier = 'supplier';

    /** Sells our goods on; orders and technical support. */
    case Distributor = 'distributor';

    public function label(): string
    {
        return match ($this) {
            self::Client => __('Client'),
            self::Partner => __('Partner'),
            self::Supplier => __('Supplier'),
            self::Distributor => __('Distributor'),
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $type) {
            $options[$type->value] = $type->label();
        }

        return $options;
    }
}
