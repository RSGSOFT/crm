<?php

declare(strict_types=1);

namespace App\Crm;

use App\Channels\ChannelManager;
use App\Channels\Data\OutgoingMessage;
use App\Channels\Exceptions\ChannelException;
use App\Crm\Exceptions\TicketDraftFailed;
use App\Crm\Exceptions\TicketNeedsClientMessage;
use App\Enums\CaseStatus;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Llm\Exceptions\LlmException;
use App\Models\Bot;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * "/newticket" written by our employee in a client's group: the same as the
 * "Start ticket" button in the panel, from Telegram. The messages go to the
 * model, the tickets it finds are created at once and the chat is told.
 *
 * Sent as a reply, it starts from the message replied to. Sent on its own,
 * it takes what was written since the last ticket point of the chat.
 *
 * Once the tickets are made the command is removed from the chat; when nothing
 * was made it stays, with the bot's hint under it.
 */
final class NewTicketCommand
{
    public const string COMMAND = '/newticket';

    public function __construct(
        private readonly TicketDrafter $drafter,
        private readonly TicketTracker $tickets,
        private readonly TicketAnnouncer $announcer,
        private readonly ChannelManager $channels,
    ) {}

    /**
     * True when the message is the command from one of ours in a client chat. Such a message is
     * never answered by the model; the caller runs handle() after it has answered the channel.
     */
    public function matches(Message $message): bool
    {
        $conversation = $message->conversation;
        $word = mb_strtolower((string) (preg_split('/[\s@]/u', trim($message->text()), 2)[0] ?? ''));

        return $word === self::COMMAND
            && $conversation !== null && ! $conversation->isSandbox() && $conversation->isClientChat()
            && (bool) $message->contact?->isStaff();
    }

    /**
     * @param  string|null  $replyToMessageId  the channel's id of the message the command answers, if any
     * @return int how many tickets were created
     */
    public function handle(Bot $bot, Message $command, ?string $replyToMessageId = null): int
    {
        $chat = $command->conversation;
        $messages = $this->batch($chat, $command, $replyToMessageId);

        if (! $messages->contains(fn (Message $message): bool => ! $this->isOurs($message))) {
            $this->say($bot, $chat, $command, __('There is no message of the client to make a ticket from. Send /newticket as a reply to the message where the problem starts.', [], $this->locale($command)));

            return 0;
        }

        try {
            $proposals = $this->drafter->propose($messages);
        } catch (LlmException|TicketDraftFailed $exception) {
            report($exception);
            $proposals = [];
        }

        $created = [];

        foreach ($proposals as $proposal) {
            try {
                $created[] = $this->tickets->openFrom($chat, $messages->whereIn('id', $proposal->messageIds)->values(), $proposal->title, $proposal->description);
            } catch (TicketNeedsClientMessage) {
                continue;
            }
        }

        // The employee asked for a ticket: when the model found none or did not answer, one is made from the whole batch.
        if ($created === []) {
            $first = $messages->first(fn (Message $message): bool => ! $this->isOurs($message));
            $title = Str::limit(trim((string) preg_replace('/\s+/u', ' ', $first->displayText())), (int) config('bots.cases.topic_length'));

            $created[] = $this->tickets->openFrom($chat, $messages, $title === '' ? '—' : $title);
        }

        $chat->update(['tickets_from_message_id' => max((int) $chat->tickets_from_message_id, (int) $messages->first()->id)]);

        foreach ($created as $ticket) {
            $this->announcer->created($ticket);
        }

        // The chat keeps the announcements, not the command. It stays in the CRM as a record of who asked.
        if (filled($command->external_message_id)) {
            $this->channels->for($bot)->delete($bot, (string) $chat->external_chat_id, (string) $command->external_message_id);
        }

        return count($created);
    }

    /**
     * The messages the command is about, oldest first, without the command itself.
     *
     * @return Collection<int, Message>
     */
    private function batch(Conversation $chat, Message $command, ?string $replyToMessageId): Collection
    {
        $limit = (int) config('bots.cases.draft_max_messages');

        // Everything a closed ticket holds stays there.
        $pickable = fn (): Builder => Message::query()
            ->where('conversation_id', $chat->id)
            ->where('id', '<', $command->id)
            ->where(fn (Builder $query) => $query
                ->whereNull('case_id')
                ->orWhereHas('case', fn (Builder $ticket) => $ticket->where('status', CaseStatus::Open)))
            ->with('contact');

        $from = $replyToMessageId === null ? null : Message::where('conversation_id', $chat->id)->where('external_message_id', $replyToMessageId)->value('id');

        if ($from !== null) {
            return $pickable()->where('id', '>=', $from)->orderBy('id')->limit($limit)->get();
        }

        $point = max((int) $chat->tickets_from_message_id, (int) $chat->sorted_until_message_id);

        return $pickable()->where('id', '>', $point)->orderByDesc('id')->limit($limit)->get()->reverse()->values();
    }

    private function say(Bot $bot, Conversation $chat, Message $command, string $text): void
    {
        try {
            $this->channels->for($bot)->send($bot, new OutgoingMessage(
                chatId: (string) $chat->external_chat_id,
                text: $text,
                replyToMessageId: $command->external_message_id,
            ));
        } catch (ChannelException $exception) {
            Log::warning('Could not answer /newticket', ['message' => $command->id, 'error' => $exception->getMessage()]);
        }
    }

    private function isOurs(Message $message): bool
    {
        return $message->role === MessageRole::Assistant || (bool) $message->contact?->isStaff();
    }

    private function locale(Message $message): string
    {
        $code = strtolower(substr((string) $message->contact?->language_code, 0, 2));

        return in_array($code, ['uz', 'ru', 'en'], true) ? $code : (string) config('app.locale');
    }

    /**
     * The command is a note for the system, not something the bot answers.
     */
    public function quiet(Message $command): void
    {
        if (in_array($command->status, [MessageStatus::Pending, MessageStatus::Processing], true)) {
            $command->update(['status' => MessageStatus::Skipped]);
        }
    }
}
