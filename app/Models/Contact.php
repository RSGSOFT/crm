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

    /**
     * One of us: an employee or a member of our management team.
     */
    public function isStaff(): bool
    {
        return in_array($this->kind, ContactKind::ours(), true);
    }

    public function isManagement(): bool
    {
        return $this->kind === ContactKind::Management;
    }

    /**
     * A ticket may be given to this person: one of ours whose position says so.
     */
    public function takesTickets(): bool
    {
        return $this->isStaff() && (bool) $this->position?->is_active && (bool) $this->position?->takes_tickets;
    }

    /**
     * Our person whose role does the tasks of the accounting group: only they close such a task.
     */
    public function doesAccounting(): bool
    {
        return $this->isStaff() && (bool) $this->position?->is_active && (bool) $this->position?->does_accounting;
    }

    /**
     * What this person does in our company, when it is set.
     */
    public function position(): BelongsTo
    {
        return $this->belongsTo(Position::class);
    }

    public function bot(): BelongsTo
    {
        return $this->belongsTo(Bot::class);
    }

    /**
     * Our employee's login to the panel, when they have one.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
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
