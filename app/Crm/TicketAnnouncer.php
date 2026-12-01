<?php

declare(strict_types=1);

namespace App\Crm;

use App\Channels\ChannelManager;
use App\Channels\Data\OutgoingButton;
use App\Channels\Data\OutgoingMessage;
use App\Channels\Exceptions\ChannelException;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Models\ConversationCase;
use App\Models\Message;
use Illuminate\Support\Facades\Log;

/**
 * Tells the client's chat that a ticket was created (its number and its title) or completed.
 */
final class TicketAnnouncer
{
    public function __construct(private readonly ChannelManager $channels) {}

    /**
     * @return bool whether the chat was told; a failed send never undoes the ticket
     */
    public function created(ConversationCase $ticket, bool $byBot = false): bool
    {
        $ticket->loadMissing(['bot', 'conversation', 'openedBy']);

        $bot = $ticket->bot;
        $conversation = $ticket->conversation;

        if ($bot === null || $conversation === null || ! $bot->is_active || $conversation->isSandbox() || ! $conversation->isClientChat()) {
            return false;
        }

        $locale = $this->locale($ticket);
        $text = __('Ticket #:id is created: «:title»', ['id' => $ticket->id, 'title' => (string) $ticket->topic], $locale);

        // Made at night or on a day off: say the exact day and hour we take it, never "tomorrow".
        if ($ticket->work_started_at !== null && $ticket->work_started_at->gt(now())) {
            $text .= ' '.__('We will take it on :date at :time.', [
                'date' => $ticket->work_started_at->timezone((string) config('bots.timezone'))->format('d.m.Y'),
                'time' => $ticket->work_started_at->timezone((string) config('bots.timezone'))->format('H:i'),
            ], $locale);
        }

        // The bot made it and nobody of ours has answered yet: say that a person takes it, so the client knows the bot is not the end.
        if ($byBot && $ticket->first_staff_reply_at === null && $ticket->assigned_contact_id === null) {
            $text .= ' '.__('A manager will take it and answer you soon.', [], $locale);
        }

        // As a reply to the client's first message of the ticket, so the group sees what it is about.
        $first = $ticket->messages()->where('role', MessageRole::User)->whereNotNull('external_message_id')->orderBy('id')->first();

        try {
            $sent = $this->channels->for($bot)->send($bot, new OutgoingMessage(
                chatId: $conversation->external_chat_id,
                text: $text,
                replyToMessageId: $first?->external_message_id,
            ));
        } catch (ChannelException $exception) {
            Log::warning('Could not tell the chat about a new ticket', ['ticket' => $ticket->id, 'error' => $exception->getMessage()]);

            return false;
        }

        // It already carries its ticket, so the tracker leaves it alone: it is not counted as an answer to the client.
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
     * Tells the chat that a ticket is completed: its number, title, when it was opened and closed,
     * and a button for the client to say it is not solved after all.
     *
     * @return bool whether the chat was told
     */
    public function closed(ConversationCase $ticket): bool
    {
        $ticket->loadMissing(['bot', 'conversation', 'openedBy']);

        $bot = $ticket->bot;
        $conversation = $ticket->conversation;

        if ($bot === null || $conversation === null || ! $bot->is_active || $conversation->isSandbox() || ! $conversation->isClientChat()) {
            return false;
        }

        $locale = $this->locale($ticket);
        $zone = (string) config('bots.timezone');
        $text = __('Ticket #:id «:title» is completed. Opened :opened, closed :closed.', [
            'id' => $ticket->id,
            'title' => (string) $ticket->topic,
            'opened' => $ticket->started_at?->timezone($zone)->format('d.m.Y H:i') ?? '—',
            'closed' => $ticket->ended_at?->timezone($zone)->format('d.m.Y H:i') ?? '—',
        ], $locale);

        try {
            $sent = $this->channels->for($bot)->send($bot, new OutgoingMessage(
                chatId: $conversation->external_chat_id,
                text: $text,
                buttons: [new OutgoingButton(__('Not solved', [], $locale), SolvedQuestion::HANDLER.':'.$ticket->id.':'.SolvedQuestion::REOPEN)],
            ));
        } catch (ChannelException $exception) {
            Log::warning('Could not tell the chat that a ticket is completed', ['ticket' => $ticket->id, 'error' => $exception->getMessage()]);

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
     * The Telegram language of the person who opened the ticket when we have its wording, otherwise the default.
     */
    private function locale(ConversationCase $ticket): string
    {
        $code = strtolower(substr((string) $ticket->openedBy?->language_code, 0, 2));

        return in_array($code, ['uz', 'ru', 'en'], true) ? $code : (string) config('app.locale');
    }
}
