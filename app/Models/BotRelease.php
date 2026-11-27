<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ReleaseKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What went live for a bot at one moment: its prompt version and its knowledge revisions.
 */
class BotRelease extends Model
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'kind' => ReleaseKind::class,
            'knowledge' => 'array',
            'created_at' => 'datetime',
        ];
    }

    public function bot(): BelongsTo
    {
        return $this->belongsTo(Bot::class);
    }

    public function promptVersion(): BelongsTo
    {
        return $this->belongsTo(BotPromptVersion::class, 'prompt_version_id');
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }

    public function evalRun(): BelongsTo
    {
        return $this->belongsTo(EvalRun::class);
    }

    public function restoredRelease(): BelongsTo
    {
        return $this->belongsTo(self::class, 'restored_release_id');
    }
}
