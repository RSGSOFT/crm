<?php

declare(strict_types=1);

namespace App\Enums;

enum EvalRunStatus: string
{
    case Pending = 'pending';
    case Running = 'running';
    case Finished = 'finished';
    case Failed = 'failed';

    public function isOver(): bool
    {
        return $this === self::Finished || $this === self::Failed;
    }

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('Waiting'),
            self::Running => __('Running'),
            self::Finished => __('Finished'),
            self::Failed => __('Stopped'),
        };
    }
}
