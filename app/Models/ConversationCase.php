<?php

declare(strict_types=1);

namespace App\Models;

use App\Crm\WorkingHours;
use App\Enums\CaseStatus;
use App\Enums\TicketKind;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Str;

/**
 * One issue inside a chat, with a start and an end.
 */
class ConversationCase extends Model
{
    protected $guarded = [];

    protected static function booted(): void
    {
        static::creating(function (ConversationCase $ticket): void {
            $ticket->uuid ??= (string) Str::uuid();
        });

        // A ticket is counted from a working hour: its own start, or the next opening after a night or a day off.
        static::saving(function (ConversationCase $ticket): void {
            if ($ticket->started_at !== null && ($ticket->work_started_at === null || $ticket->isDirty('started_at'))) {
                $ticket->work_started_at = WorkingHours::next($ticket->started_at);
            }
        });
    }

    protected function casts(): array
    {
        return [
            'status' => CaseStatus::class,
            'kind' => TicketKind::class,
            'started_at' => 'datetime',
            'work_started_at' => 'datetime',
            'ended_at' => 'datetime',
            'first_reply_at' => 'datetime',
            'first_staff_reply_at' => 'datetime',
            'solved_asked_at' => 'datetime',
            'last_message_at' => 'datetime',
        ];
    }

    public function bot(): BelongsTo
    {
        return $this->belongsTo(Bot::class);
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(CompanyLocation::class, 'company_location_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'assigned_contact_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(TicketCategory::class, 'category_id');
    }

    public function closedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'closed_by_user_id');
    }

    /**
     * True when the ticket came at night or on a day off and waits for the next working hour.
     */
    public function startedOutsideWorkingHours(): bool
    {
        return $this->started_at !== null && $this->work_started_at !== null && $this->work_started_at->gt($this->started_at);
    }

    public function isOpen(): bool
    {
        return $this->status === CaseStatus::Open;
    }

    public function openedBy(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'opened_by_contact_id');
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class, 'case_id');
    }

    /**
     * The AI's own solution of the ticket and, once closed, its report.
     */
    public function report(): HasOne
    {
        return $this->hasOne(TicketReport::class, 'case_id');
    }
}
