<?php

declare(strict_types=1);

namespace App\Enums;

enum EvalVerdict: string
{
    case Pending = 'pending';
    case Pass = 'pass';
    case Fail = 'fail';

    /** The bot or the checker did not answer, so there is no verdict. */
    case Error = 'error';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Waiting'),
            self::Pass => __('Good'),
            self::Fail => __('Bad'),
            self::Error => __('No answer'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'neutral',
            self::Pass => 'success',
            self::Fail => 'danger',
            self::Error => 'warning',
        };
    }
}
