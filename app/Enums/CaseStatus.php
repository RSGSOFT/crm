<?php

declare(strict_types=1);

namespace App\Enums;

enum CaseStatus: string
{
    case Open = 'open';
    case Resolved = 'resolved';
    case Abandoned = 'abandoned';

    public function label(): string
    {
        return match ($this) {
            self::Open => __('Open'),
            self::Resolved => __('Solved'),
            self::Abandoned => __('Left without an answer'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Open => 'warning',
            self::Resolved => 'success',
            self::Abandoned => 'danger',
        };
    }
}
