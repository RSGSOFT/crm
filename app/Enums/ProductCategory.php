<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What kind of thing a product of the catalogue is.
 */
enum ProductCategory: string
{
    case Scale = 'scale';
    case Scanner = 'scanner';
    case CashRegister = 'cash_register';
    case Printer = 'printer';
    case Software = 'software';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Scale => __('Scale'),
            self::Scanner => __('Scanner'),
            self::CashRegister => __('Cash register'),
            self::Printer => __('Printer'),
            self::Software => __('Software'),
            self::Other => __('Other'),
        };
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $category) {
            $options[$category->value] = $category->label();
        }

        return $options;
    }
}
