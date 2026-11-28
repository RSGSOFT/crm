<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\CompanyType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

/**
 * A client of the workspace. A Telegram group belongs to one company; a
 * company can have several groups. People are not tied to a company.
 */
class Company extends Model
{
    protected $guarded = [];

    protected $attributes = ['type' => 'client'];

    protected function casts(): array
    {
        return ['auto_created' => 'boolean', 'auto_tickets' => 'boolean', 'read_images' => 'boolean', 'type' => CompanyType::class];
    }

    protected static function booted(): void
    {
        static::creating(function (Company $company): void {
            $company->uuid ??= (string) Str::uuid();
        });
    }

    /**
     * Page addresses carry the uuid, so client numbers are not exposed or guessable.
     */
    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function locations(): HasMany
    {
        return $this->hasMany(CompanyLocation::class);
    }

    /**
     * What the client has: products of the catalogue with a quantity and a shop.
     */
    public function products(): HasMany
    {
        return $this->hasMany(CompanyProduct::class);
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    public function tickets(): HasMany
    {
        return $this->hasMany(ConversationCase::class);
    }
}
