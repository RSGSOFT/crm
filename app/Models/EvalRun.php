<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\EvalRunStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One run of a bot's test questions.
 */
class EvalRun extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => EvalRunStatus::class,
            'finished_at' => 'datetime',
        ];
    }

    public function bot(): BelongsTo
    {
        return $this->belongsTo(Bot::class);
    }

    public function starter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'started_by');
    }

    public function results(): HasMany
    {
        return $this->hasMany(EvalResult::class);
    }
}
