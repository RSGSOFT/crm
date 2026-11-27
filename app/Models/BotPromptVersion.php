<?php

declare(strict_types=1);

namespace App\Models;

use Database\Factories\BotPromptVersionFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * One version of a bot's prompt. A draft (published_at is null) can be edited;
 * once published, a version is history and never changes.
 */
class BotPromptVersion extends Model
{
    /** @use HasFactory<BotPromptVersionFactory> */
    use HasFactory;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::updating(function (self $version): void {
            if ($version->getOriginal('published_at') !== null && $version->isDirty(['system_prompt', 'examples'])) {
                throw new LogicException("Prompt version {$version->version} is published and cannot be edited. Edit the draft instead.");
            }
        });
    }

    protected function casts(): array
    {
        return [
            'examples' => 'array',
            'published_at' => 'datetime',
        ];
    }

    public function bot(): BelongsTo
    {
        return $this->belongsTo(Bot::class);
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function isDraft(): bool
    {
        return $this->published_at === null;
    }
}
