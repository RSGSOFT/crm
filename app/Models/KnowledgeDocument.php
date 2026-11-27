<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\KnowledgeStatus;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A knowledge document. `content` is the text being edited; the bot searches
 * the published revision, which changes only when a release is published.
 */
class KnowledgeDocument extends Model
{
    protected $guarded = [];

    protected $attributes = ['status' => 'draft'];

    protected function casts(): array
    {
        return [
            'meta' => 'array',
            'status' => KnowledgeStatus::class,
            'archive_requested' => 'boolean',
            'indexed_at' => 'datetime',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function bot(): BelongsTo
    {
        return $this->belongsTo(Bot::class);
    }

    public function chunks(): HasMany
    {
        return $this->hasMany(KnowledgeChunk::class);
    }

    public function revisions(): HasMany
    {
        return $this->hasMany(KnowledgeDocumentRevision::class);
    }

    public function publishedRevision(): BelongsTo
    {
        return $this->belongsTo(KnowledgeDocumentRevision::class, 'published_revision_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
