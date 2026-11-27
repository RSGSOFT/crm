<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ContactKind;
use Database\Factories\ContactFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Contact extends Model
{
    /** @use HasFactory<ContactFactory> */
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['meta' => 'array', 'kind' => ContactKind::class];
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function isStaff(): bool
    {
        return $this->kind === ContactKind::Staff;
    }

    public function bot(): BelongsTo
    {
        return $this->belongsTo(Bot::class);
    }

    public function displayName(): string
    {
        $name = trim($this->first_name.' '.$this->last_name);

        if ($name !== '') {
            return $name;
        }

        return $this->username ?: 'User '.$this->external_id;
    }
}
