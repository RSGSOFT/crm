<?php

declare(strict_types=1);

namespace App\Crm;

use App\Channels\ChannelManager;
use App\Channels\Data\ActionReply;
use App\Channels\Data\IncomingAction;
use App\Channels\Data\OutgoingButton;
use App\Channels\Data\OutgoingMessage;
use App\Channels\Exceptions\ChannelException;
use App\Enums\BotMode;
use App\Enums\CaseStatus;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Models\Bot;
use App\Models\Contact;
use App\Models\ConversationCase;
use App\Models\Message;
use Illuminate\Support\Facades\Log;

/**
 * After an answer and a pause the bot asks the client whether the question is
 * solved. "Yes" closes the ticket; "No" keeps it open and tells the operators.
 */
final class SolvedQuestion
{
    public const HANDLER = 'ticket';

    public const SOLVED = 'solved';

    public const NOT_SOLVED = 'not_solved';

    public const CLOSED_BY_CLIENT = 'client';

    /** The button under "Ticket #N is completed": the client says it is not solved after all. */
    public const REOPEN = 'reopen';

    public function __construct(
        private readonly ChannelManager $channels,
        private readonly TicketTracker $tickets,
    ) {}

    /**
     * Asks in every ticket that was answered and then went quiet. Once per ticket.
     *
     * @return int how many questions were sent
     */
    public function askWhereQuiet(): int
    {
        $minutes = (int) config('bots.cases.ask_solved_after_minutes');

        if ($minutes <= 0) {
            return 0;
        }

        // Nobody is asked at night or on a day off: the question waits for the next working hour.
        if (! WorkingHours::isOpen(now())) {
            return 0;
        }

        $asked = 0;

        ConversationCase::where('status', CaseStatus::Open)
            ->whereNotNull('first_reply_at')
            ->whereNull('solved_asked_at')
            ->where('last_message_at', '<=', now()->subMinutes($minutes))
            ->with(['bot', 'conversation', 'openedBy'])
            ->orderBy('id')
            ->limit(50)
            ->get()
            ->each(function (ConversationCase $ticket) use (&$asked): void {
                if ($this->ask($ticket)) {
                    $asked++;
                }
            });

        return $asked;
    }

    public function ask(ConversationCase $ticket): bool
    {
        $bot = $ticket->bot;
        $conversation = $ticket->conversation;

        if ($bot === null || $conversation === null || ! $bot->is_active || ! $conversation->isClientChat()) {
            return false;
        }

        // In learning mode the bot writes nothing to a client by itself.
        if ($bot->mode === BotMode::Learning) {
            return false;
        }

        $last = $ticket->messages()->with('contact')->orderByDesc('id')->first();

        // The client wrote last and is still waiting for us: asking "is it solved?" now would be wrong.
        if ($last === null || ($last->role === MessageRole::User && ! $last->contact?->isStaff())) {
            return false;
        }

        $locale = $this->locale($ticket->openedBy);
        $text = __('Is your question solved? «:topic»', ['topic' => (string) $ticket->topic], $locale);

        // Marked before sending: a failed send must not make the bot ask again and again.
        $ticket->update(['solved_asked_at' => now()]);

        try {
            $sent = $this->channels->for($bot)->send($bot, new OutgoingMessage(
                chatId: $conversation->external_chat_id,
                text: $text,
                buttons: [
                    new OutgoingButton(__('Yes, solved', [], $locale), self::HANDLER.':'.$ticket->id.':yes'),
                    new OutgoingButton(__('No, not yet', [], $locale), self::HANDLER.':'.$ticket->id.':no'),
                ],
            ));
        } catch (ChannelException $exception) {
            Log::warning('Could not ask whether a ticket is solved', ['ticket' => $ticket->id, 'error' => $exception->getMessage()]);

            return false;
        }

        Message::create([
            'workspace_id' => $ticket->workspace_id,
            'bot_id' => $ticket->bot_id,
            'conversation_id' => $ticket->conversation_id,
            'case_id' => $ticket->id,
            'role' => MessageRole::Assistant,
            'content' => Message::textContent($text),
            'external_message_id' => $sent->externalMessageId,
            'status' => MessageStatus::Sent,
        ]);

        return true;
    }

    /**
     * A person pressed "Yes" or "No" under the question.
     */
    public function answer(Bot $bot, IncomingAction $action): ?ActionReply
    {
        [$ticketId, $choice] = $action->arguments() + [null, null];

        $ticket = ConversationCase::where('bot_id', $bot->id)->with(['conversation', 'openedBy'])->find((int) $ticketId);

        if ($ticket === null || $ticket->conversation?->external_chat_id !== $action->chatId || ! in_array($choice, ['yes', 'no', self::REOPEN], true)) {
            return null;
        }

        $presser = Contact::where('bot_id', $bot->id)->where('external_id', $action->sender->externalId)->first();
        $locale = $this->locale($presser ?? $ticket->openedBy);

        // The verdict is the client's: our own employee must not answer for them.
        if ($presser?->isStaff()) {
            return new ActionReply(__('Only the client can answer this.', [], $locale));
        }

        $topic = ['topic' => (string) $ticket->topic];

        if ($choice === self::REOPEN) {
            return $this->reopen($bot, $ticket, $locale);
        }

        if (! $ticket->isOpen()) {
            return new ActionReply(__('This question is already closed.', [], $locale));
        }

        if ($choice === 'yes') {
            $ticket->update(['client_verdict' => self::SOLVED]);
            $this->tickets->close($ticket, reason: self::CLOSED_BY_CLIENT);

            return new ActionReply(__('Thank you!', [], $locale), __('Thank you! The question «:topic» is marked as solved.', $topic, $locale));
        }

        $ticket->update(['client_verdict' => self::NOT_SOLVED]);
        $this->tellOperators($bot, $ticket);

        return new ActionReply(__('Understood.', [], $locale), __('Understood. We have told our specialists that «:topic» is not solved yet.', $topic, $locale));
    }

    /**
     * "Not solved" under the notice that a ticket is completed: the ticket opens again and the operators are told.
     * Only a ticket the bot closed on the client's thanks, and only for a few days.
     */
    private function reopen(Bot $bot, ConversationCase $ticket, string $locale): ActionReply
    {
        if ($ticket->isOpen()) {
            return new ActionReply(__('This ticket is already open.', [], $locale));
        }

        if ($ticket->closed_reason !== TicketTracker::CLOSED_BY_THANKS
            || $ticket->ended_at === null
            || $ticket->ended_at->lt(now()->subDays((int) config('bots.cases.reopen_days')))) {
            return new ActionReply(__('This ticket cannot be opened again. Please write your question in the chat.', [], $locale));
        }

        $this->tickets->reopen($ticket);
        $ticket->update(['client_verdict' => self::NOT_SOLVED]);
        $this->tellOperators($bot, $ticket);

        return new ActionReply(
            __('Understood.', [], $locale),
            __('Ticket #:id «:topic» is open again. We have told our specialists.', ['id' => $ticket->id, 'topic' => (string) $ticket->topic], $locale),
        );
    }

    private function tellOperators(Bot $bot, ConversationCase $ticket): void
    {
        if (blank($bot->handoff_chat_id)) {
            return;
        }

        try {
            $this->channels->for($bot)->send($bot, new OutgoingMessage(
                chatId: (string) $bot->handoff_chat_id,
                text: __('The client says the question is not solved: #:id «:topic», chat «:chat».', [
                    'id' => $ticket->id,
                    'topic' => (string) $ticket->topic,
                    'chat' => (string) ($ticket->conversation?->title ?? $ticket->openedBy?->displayName()),
                ], (string) config('app.locale')),
            ));
        } catch (ChannelException $exception) {
            Log::warning('Could not tell the operators about an unsolved ticket', ['ticket' => $ticket->id, 'error' => $exception->getMessage()]);
        }
    }

    /**
     * The language the bot writes in: the person's Telegram language when we have its wording, otherwise the default.
     */
    private function locale(?Contact $contact): string
    {
        $code = strtolower(substr((string) $contact?->language_code, 0, 2));

        return in_array($code, ['uz', 'ru', 'en'], true) ? $code : (string) config('app.locale');
    }
}
