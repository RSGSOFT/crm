<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BotVariant;
use App\Enums\EvalVerdict;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One test question answered by one variant of the bot in one run.
 */
class EvalResult extends Model
{
    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'variant' => BotVariant::class,
            'verdict' => EvalVerdict::class,
            'teacher_verdict' => EvalVerdict::class,
            'tools' => 'array',
        ];
    }

    public function run(): BelongsTo
    {
        return $this->belongsTo(EvalRun::class, 'eval_run_id');
    }

    public function case(): BelongsTo
    {
        return $this->belongsTo(EvalCase::class, 'eval_case_id');
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }
}
