<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * What a colleague asked of the accountant in the accounting group. Open until the accountant says it is done.
 */
class Task extends Model
{
    public const string OPEN = 'open';

    public const string DONE = 'done';

    /** What is asked for. The model picks one; anything else is "other". */
    public const array KINDS = ['agreement', 'invoice', 'power_of_attorney', 'waybill', 'act', 'reconciliation', 'payment', 'other'];

    public const int TITLE_LENGTH = 200;

    public const int DETAILS_LENGTH = 1500;

    protected $guarded = [];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['not_yet_at' => 'datetime', 'done_at' => 'datetime'];
    }

    public function isOpen(): bool
    {
        return $this->status === self::OPEN;
    }

    public static function kindLabel(string $kind, ?string $locale = null): string
    {
        return match ($kind) {
            'agreement' => __('Agreement', [], $locale),
            'invoice' => __('Invoice', [], $locale),
            'power_of_attorney' => __('Power of attorney', [], $locale),
            'waybill' => __('Waybill', [], $locale),
            'act' => __('Act', [], $locale),
            'reconciliation' => __('Reconciliation statement', [], $locale),
            'payment' => __('Payment', [], $locale),
            default => __('Other request', [], $locale),
        };
    }

    /**
     * The client the task is about, as a person reads it; empty when the request named none.
     */
    public function clientLabel(): string
    {
        return (string) ($this->company?->name ?? $this->client_name ?? '');
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function bot(): BelongsTo
    {
        return $this->belongsTo(Bot::class);
    }

    public function message(): BelongsTo
    {
        return $this->belongsTo(Message::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'requested_by_contact_id');
    }

    public function doneBy(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'done_by_contact_id');
    }
}
