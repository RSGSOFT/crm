<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ChatPurpose;
use App\Enums\ChatType;
use App\Enums\CompanyType;
use App\Enums\ConversationSource;
use App\Enums\ConversationStatus;
use Database\Factories\ConversationFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Conversation extends Model
{
    /** @use HasFactory<ConversationFactory> */
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'status' => ConversationStatus::class,
            'chat_type' => ChatType::class,
            'source' => ConversationSource::class,
            'last_message_at' => 'datetime',
            'listen_voice' => 'boolean',
            'auto_tickets' => 'boolean',
            'clarifications_asked' => 'integer',
            'purpose' => ChatPurpose::class,
        ];
    }

    /**
     * Whether voice messages of this chat are turned into text: the chat's own setting, or the bot's.
     */
    public function listensToVoice(): bool
    {
        return $this->listen_voice ?? ($this->bot?->listensToVoice() ?? false);
    }

    public function bot(): BelongsTo
    {
        return $this->belongsTo(Bot::class);
    }

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function location(): BelongsTo
    {
        return $this->belongsTo(CompanyLocation::class, 'company_location_id');
    }

    /**
     * Labels an admin put on this chat; a chat can have several.
     */
    public function tags(): BelongsToMany
    {
        return $this->belongsToMany(Tag::class)->orderBy('name');
    }

    /**
     * Our employee who answers for this group (our own groups only).
     */
    public function responsible(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'responsible_contact_id');
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function messages(): HasMany
    {
        return $this->hasMany(Message::class);
    }

    public function cases(): HasMany
    {
        return $this->hasMany(ConversationCase::class);
    }

    /**
     * Test and eval conversations must not cause real actions.
     */
    public function isSandbox(): bool
    {
        return ($this->source ?? ConversationSource::Live)->isSandbox();
    }

    /**
     * Tickets are tracked only where clients write, not in our own groups.
     */
    public function isClientChat(): bool
    {
        return ($this->purpose ?? ChatPurpose::Client) === ChatPurpose::Client;
    }

    /**
     * True when the sorting agent may create tickets in this chat by itself: its client is switched on for that.
     * A chat with no client, and a client that is not switched on, get tickets only by hand.
     */
    public function createsTicketsAutomatically(): bool
    {
        // Set for this group: on works in a group with no client yet too, never for a partner, supplier or distributor.
        if ($this->auto_tickets !== null) {
            return $this->auto_tickets && $this->isWithClient();
        }

        return $this->company_id !== null
            && Company::whereKey($this->company_id)->where('auto_tickets', true)->where('type', CompanyType::Client)->exists();
    }

    /**
     * False when the chat belongs to a partner, a supplier or a distributor: tickets never open there by themselves.
     * A chat with no company yet counts as a client's.
     */
    public function isWithClient(): bool
    {
        return $this->company_id === null || Company::whereKey($this->company_id)->where('type', CompanyType::Client)->exists();
    }

    public function isGroup(): bool
    {
        return $this->chat_type === ChatType::Group;
    }
}
