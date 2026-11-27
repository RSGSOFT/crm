<?php

declare(strict_types=1);

namespace App\Crm;

use App\Enums\CaseStatus;
use App\Enums\ContactKind;
use App\Enums\MessageRole;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\ConversationCase;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Files every message of a real chat under a ticket.
 *
 * A ticket opens when a client writes and the chat has no open ticket. Answers
 * of our employees and of the bot join the open ticket. No model is called here.
 */
final class TicketTracker
{
    public const CLOSED_BY_HAND = 'manual';

    public const CLOSED_BY_SILENCE = 'silence';

    public function __construct(private readonly Clients $clients) {}

    /**
     * Called just before a message is saved: sets its ticket.
     */
    public function file(Message $message): void
    {
        if ($message->case_id !== null || $message->conversation_id === null) {
            return;
        }

        DB::transaction(function () use ($message): void {
            // The lock keeps two messages arriving together from opening two tickets.
            $conversation = Conversation::whereKey($message->conversation_id)->lockForUpdate()->first();

            if ($conversation === null || $conversation->isSandbox()) {
                return;
            }

            // A new group gets a client named after it (or is recognised as our operators' group).
            $this->clients->forGroup($conversation);

            if (! $conversation->isClientChat()) {
                return;
            }

            $ticket = $this->openTicket($conversation);
            $now = now();

            if ($message->role === MessageRole::Assistant) {
                if ($ticket !== null) {
                    $ticket->first_reply_at ??= $now;
                }
            } else {
                $contact = $message->contact_id === null ? null : Contact::find($message->contact_id);

                if ($contact?->isStaff()) {
                    if ($ticket !== null) {
                        $ticket->first_reply_at ??= $now;
                        $ticket->first_staff_reply_at ??= $now;
                        $ticket->assigned_contact_id ??= $contact->id;
                    }
                } else {
                    $this->markAsClientSide($contact);
                    $ticket ??= $this->open($conversation, $contact, $message);
                }
            }

            if ($ticket === null) {
                return;
            }

            $ticket->last_message_at = $now;
            $ticket->save();
            $message->case_id = $ticket->id;
        });
    }

    public function close(ConversationCase $ticket, ?User $by = null, string $reason = self::CLOSED_BY_HAND, CaseStatus $status = CaseStatus::Resolved): void
    {
        if (! $ticket->isOpen()) {
            return;
        }

        $ticket->update([
            'status' => $status,
            'closed_reason' => $reason,
            'closed_by_user_id' => $by?->id,
            'ended_at' => now(),
        ]);
    }

    /**
     * Closes tickets nobody wrote in for a long time: answered ones as resolved,
     * unanswered ones as abandoned.
     *
     * @return int how many tickets were closed
     */
    public function closeSilent(): int
    {
        $hours = (int) config('bots.cases.silence_hours');

        if ($hours <= 0) {
            return 0;
        }

        $closed = 0;

        ConversationCase::where('status', CaseStatus::Open)
            ->where('last_message_at', '<', now()->subHours($hours))
            ->orderBy('id')
            ->limit(200)
            ->get()
            ->each(function (ConversationCase $ticket) use (&$closed): void {
                $this->close(
                    $ticket,
                    reason: self::CLOSED_BY_SILENCE,
                    status: $ticket->first_reply_at === null ? CaseStatus::Abandoned : CaseStatus::Resolved,
                );
                $closed++;
            });

        return $closed;
    }

    private function openTicket(Conversation $conversation): ?ConversationCase
    {
        return ConversationCase::where('conversation_id', $conversation->id)
            ->where('status', CaseStatus::Open)
            ->orderByDesc('id')
            ->first();
    }

    private function open(Conversation $conversation, ?Contact $contact, Message $message): ConversationCase
    {
        $topic = Str::limit(trim((string) preg_replace('/\s+/u', ' ', $message->displayText())), (int) config('bots.cases.topic_length'));

        return new ConversationCase([
            'workspace_id' => $conversation->workspace_id,
            'bot_id' => $conversation->bot_id,
            'conversation_id' => $conversation->id,
            'opened_by_contact_id' => $contact?->id,
            // The client always comes from the chat. A private chat has none until an admin links it.
            'company_id' => $conversation->company_id,
            'company_location_id' => $conversation->company_location_id,
            'status' => CaseStatus::Open,
            'topic' => $topic === '' ? null : $topic,
            'started_at' => now(),
        ]);
    }

    /**
     * A person who is not ours and writes in a client chat is a client's employee, until an admin says otherwise.
     * People are not tied to one client: the same person may write in the groups of several.
     */
    private function markAsClientSide(?Contact $contact): void
    {
        if ($contact !== null && $contact->kind === ContactKind::Unknown) {
            $contact->update(['kind' => ContactKind::Client]);
        }
    }
}
