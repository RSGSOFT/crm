<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A test question of a bot: what a customer writes and what a good answer must contain.
 */
class EvalCase extends Model
{
    protected $guarded = [];

    protected $attributes = ['is_active' => true, 'is_critical' => false, 'source' => 'manual'];

    protected function casts(): array
    {
        return [
            'expected_tools' => 'array',
            'is_active' => 'boolean',
            'is_critical' => 'boolean',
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

    public function results(): HasMany
    {
        return $this->hasMany(EvalResult::class);
    }

    /**
     * @return list<string>
     */
    public function expectedToolNames(): array
    {
        return array_values(array_filter($this->expected_tools ?? [], is_string(...)));
    }
}
