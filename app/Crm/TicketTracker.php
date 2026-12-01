<?php

declare(strict_types=1);

namespace App\Crm;

use App\Crm\Exceptions\TicketNeedsClientMessage;
use App\Enums\CaseStatus;
use App\Enums\MessageRole;
use App\Enums\TicketKind;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\ConversationCase;
use App\Models\Message;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Files every message of a real chat under a ticket.
 *
 * A ticket opens when a client writes and the chat has no open ticket. Answers
 * of our employees and of the bot join the open ticket. No model is called here.
 * A person can also start a ticket by hand from chosen messages (openFrom).
 *
 * With bots.cases.auto_sort on, messages of the client wait instead, and the
 * sorting agent (TicketSorter) decides once a minute which ticket they belong to.
 */
final class TicketTracker
{
    public const CLOSED_BY_HAND = 'manual';

    public const CLOSED_BY_SILENCE = 'silence';

    /** The client wrote that it is solved ("rahmat, ishladi"); the sorting agent saw it. */
    public const CLOSED_BY_THANKS = 'thanks';

    public const TITLE_LENGTH = 255;

    public const DESCRIPTION_LENGTH = 5000;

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

            if (! $conversation->isClientChat()) {
                return;
            }

            // Partners, suppliers and distributors: a ticket is made only by hand, whatever the mode.
            if ((bool) config('bots.cases.auto_sort') || ! $conversation->isWithClient()) {
                $this->fileForSorter($conversation, $message);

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

                        if ($contact->takesTickets()) {
                            $ticket->assigned_contact_id ??= $contact->id;
                        }
                    }
                } else {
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

    /**
     * The sorting agent is on for the platform. Whether it creates tickets in this chat is set per client.
     *
     * Client switched on: a message of the client waits for the agent; our own message joins a ticket at once
     * only when there is no doubt (nothing is waiting and the chat has exactly one open ticket).
     *
     * Client not switched on (or the chat has no client): nothing is created by itself. A message joins the
     * ticket a person opened only while the chat has exactly one open ticket.
     */
    private function fileForSorter(Conversation $conversation, Message $message): void
    {
        $contact = $message->contact_id === null ? null : Contact::find($message->contact_id);
        $ours = $message->role === MessageRole::Assistant || (bool) $contact?->isStaff();

        if ($conversation->createsTicketsAutomatically()) {
            if (! $ours) {
                return;
            }

            $waiting = Message::where('conversation_id', $conversation->id)
                ->where('id', '>', (int) $conversation->sorted_until_message_id)
                ->whereNull('case_id')
                ->exists();

            if ($waiting) {
                return;
            }
        }

        $open = ConversationCase::where('conversation_id', $conversation->id)->where('status', CaseStatus::Open)->limit(2)->get();

        if ($open->count() !== 1) {
            return;
        }

        $ticket = $open->first();
        $now = now();

        if ($ours) {
            $ticket->first_reply_at ??= $now;
        }

        if ($ours && $message->role !== MessageRole::Assistant) {
            $ticket->first_staff_reply_at ??= $now;

            if ($contact?->takesTickets()) {
                $ticket->assigned_contact_id ??= $contact->id;
            }
        }

        $ticket->last_message_at = $now;
        $ticket->save();
        $message->case_id = $ticket->id;
    }

    /**
     * Messages the sorting agent placed into an open ticket: they join it, answers of ours are counted
     * from the time they were written, and the description is replaced when a new one is given.
     *
     * @param  Collection<int, Message>  $messages  messages of the ticket's chat, with the contact loaded
     */
    public function attach(ConversationCase $ticket, Collection $messages, ?string $description = null): void
    {
        $messages = $messages->where('conversation_id', $ticket->conversation_id)->sortBy('id')->values();

        if ($messages->isEmpty() || ! $ticket->isOpen()) {
            return;
        }

        $earliest = fn (mixed $a, mixed $b): mixed => $a === null ? $b : ($b === null ? $a : min($a, $b));
        $answers = $messages->filter(fn (Message $message): bool => $message->role === MessageRole::Assistant || (bool) $message->contact?->isStaff());
        $staffAnswer = $answers->first(fn (Message $message): bool => $message->role !== MessageRole::Assistant);

        Message::whereIn('id', $messages->pluck('id'))->update(['case_id' => $ticket->id]);

        $ticket->update([
            'first_reply_at' => $earliest($ticket->first_reply_at, $answers->first()?->created_at),
            'first_staff_reply_at' => $earliest($ticket->first_staff_reply_at, $staffAnswer?->created_at),
            'assigned_contact_id' => $ticket->assigned_contact_id ?? $this->ownerAmong($answers),
            'last_message_at' => max($ticket->last_message_at, $messages->last()->created_at),
            'summary' => filled($description) ? mb_substr((string) $description, 0, self::DESCRIPTION_LENGTH) : $ticket->summary,
        ]);
    }

    /**
     * Who becomes the owner of a ticket by answering in it: the first of ours whose position takes tickets.
     * An answer of anyone else of ours counts as an answer, not as taking the ticket.
     *
     * @param  Collection<int, Message>  $answers  our messages of the ticket, oldest first, with the contact loaded
     */
    private function ownerAmong(Collection $answers): ?int
    {
        return $answers->first(fn (Message $message): bool => $message->role !== MessageRole::Assistant && (bool) $message->contact?->takesTickets())?->contact_id;
    }

    /**
     * The simple rule for messages the agent could not sort: each joins the latest open ticket of the chat,
     * and a message of the client opens one when there is none.
     *
     * @param  Collection<int, Message>  $messages  messages of this chat, with the contact loaded
     */
    public function placeSimply(Conversation $conversation, Collection $messages): void
    {
        foreach ($messages->where('conversation_id', $conversation->id)->sortBy('id')->values() as $message) {
            $ticket = $this->openTicket($conversation);
            $ours = $message->role === MessageRole::Assistant || (bool) $message->contact?->isStaff();

            if ($ticket === null && $ours) {
                continue;
            }

            if ($ticket === null) {
                $ticket = $this->open($conversation, $message->contact, $message);
                $ticket->started_at = $message->created_at ?? now();
                $ticket->last_message_at = $message->created_at ?? now();
                $ticket->save();
                Message::whereKey($message->id)->update(['case_id' => $ticket->id]);

                continue;
            }

            $this->attach($ticket, new Collection([$message]));
        }
    }

    /**
     * A ticket a person starts by hand from chosen messages of a client chat.
     * The messages move into it; an open ticket left with no messages is removed.
     *
     * @param  Collection<int, Message>  $messages  messages of this chat, with the contact loaded
     *
     * @throws TicketNeedsClientMessage
     */
    public function openFrom(Conversation $conversation, Collection $messages, string $title, ?string $description = null, ?TicketKind $kind = null, ?int $categoryId = null): ConversationCase
    {
        $messages = $messages->where('conversation_id', $conversation->id)->sortBy('id')->values();
        $isOurs = fn (Message $message): bool => $message->role === MessageRole::Assistant || (bool) $message->contact?->isStaff();

        // Our own words are never the reason for a ticket: it starts at the first message of the client.
        $first = $messages->first(fn (Message $message): bool => ! $isOurs($message));

        if ($first === null || $conversation->isSandbox() || ! $conversation->isClientChat()) {
            throw new TicketNeedsClientMessage('A ticket starts from a message of the client in a client chat.');
        }

        $answers = $messages->filter(fn (Message $message): bool => $message->id > $first->id && $isOurs($message));
        $staffAnswer = $answers->first(fn (Message $message): bool => $message->role !== MessageRole::Assistant);

        return DB::transaction(function () use ($conversation, $messages, $first, $answers, $staffAnswer, $title, $description, $kind, $categoryId): ConversationCase {
            $ticket = ConversationCase::create([
                'workspace_id' => $conversation->workspace_id,
                'bot_id' => $conversation->bot_id,
                'conversation_id' => $conversation->id,
                'opened_by_contact_id' => $first->contact_id,
                'company_id' => $conversation->company_id,
                'company_location_id' => $conversation->company_location_id,
                'assigned_contact_id' => $this->ownerAmong($answers),
                'status' => CaseStatus::Open,
                'kind' => $kind,
                'category_id' => $categoryId,
                'topic' => mb_substr($title, 0, self::TITLE_LENGTH),
                'summary' => filled($description) ? mb_substr((string) $description, 0, self::DESCRIPTION_LENGTH) : null,
                'started_at' => $first->created_at ?? now(),
                'first_reply_at' => $answers->first()?->created_at,
                'first_staff_reply_at' => $staffAnswer?->created_at,
                'last_message_at' => $messages->last()->created_at ?? now(),
            ]);

            $left = $messages->pluck('case_id')->filter()->unique()->values();

            Message::whereIn('id', $messages->pluck('id'))->update(['case_id' => $ticket->id]);

            ConversationCase::whereIn('id', $left)->where('status', CaseStatus::Open)->whereDoesntHave('messages')->delete();

            return $ticket;
        });
    }

    /**
     * Two open tickets that may become one: only tickets of the same chat (the same chat_id).
     */
    public function canMerge(ConversationCase $into, ConversationCase $other): bool
    {
        return $into->id !== $other->id && $into->isOpen() && $other->isOpen()
            && $into->workspace_id === $other->workspace_id
            && $into->conversation_id === $other->conversation_id;
    }

    /**
     * Joins the other ticket into this one: its messages move over, the earliest times win, and it is removed.
     */
    public function merge(ConversationCase $into, ConversationCase $other): void
    {
        if (! $this->canMerge($into, $other)) {
            return;
        }

        DB::transaction(function () use ($into, $other): void {
            $earliest = fn (mixed $a, mixed $b): mixed => $a === null ? $b : ($b === null ? $a : min($a, $b));

            Message::where('case_id', $other->id)->update(['case_id' => $into->id]);

            $into->update([
                'started_at' => $earliest($into->started_at, $other->started_at),
                'opened_by_contact_id' => $other->started_at < $into->started_at ? $other->opened_by_contact_id : $into->opened_by_contact_id,
                'first_reply_at' => $earliest($into->first_reply_at, $other->first_reply_at),
                'first_staff_reply_at' => $earliest($into->first_staff_reply_at, $other->first_staff_reply_at),
                'assigned_contact_id' => $into->assigned_contact_id ?? $other->assigned_contact_id,
                'last_message_at' => max($into->last_message_at, $other->last_message_at),
                'solved_asked_at' => $into->solved_asked_at ?? $other->solved_asked_at,
                'summary' => mb_substr(implode("\n\n", array_unique(array_filter([trim((string) $into->summary), trim((string) $other->summary)]))), 0, self::DESCRIPTION_LENGTH) ?: null,
            ]);

            $other->delete();
        });
    }

    public function close(ConversationCase $ticket, ?User $by = null, string $reason = self::CLOSED_BY_HAND, CaseStatus $status = CaseStatus::Resolved): void
    {
        if (! $ticket->isOpen()) {
            return;
        }

        // Closed by itself (thanks, the client's button, silence): the ticket is owned by whoever of ours did the most in it.
        // Closed by a person: whoever they assigned stays.
        $owner = $by === null ? $this->mostActive($ticket) : null;

        $ticket->update([
            'status' => $status,
            'closed_reason' => $reason,
            'closed_by_user_id' => $by?->id,
            'ended_at' => now(),
        ] + ($owner === null ? [] : ['assigned_contact_id' => $owner]));
    }

    /**
     * Opens a closed ticket again: the client said it is not solved after all.
     */
    public function reopen(ConversationCase $ticket): void
    {
        if ($ticket->isOpen()) {
            return;
        }

        $ticket->update([
            'status' => CaseStatus::Open,
            'closed_reason' => null,
            'closed_by_user_id' => null,
            'ended_at' => null,
            'last_message_at' => now(),
        ]);
    }

    /**
     * The employee of ours whose role takes tickets and who wrote the most messages in the ticket;
     * on a tie the one who wrote first. Null when none of them wrote.
     */
    public function mostActive(ConversationCase $ticket): ?int
    {
        $counts = [];

        $ticket->messages()
            ->where('role', MessageRole::User)
            ->whereNotNull('contact_id')
            ->with('contact')
            ->orderBy('id')
            ->get()
            ->each(function (Message $message) use (&$counts): void {
                if ($message->contact?->takesTickets()) {
                    $counts[$message->contact_id] = ($counts[$message->contact_id] ?? 0) + 1;
                }
            });

        if ($counts === []) {
            return null;
        }

        // arsort keeps the order of equal counts, so the first to write wins a tie.
        arsort($counts);

        return (int) array_key_first($counts);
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
}
