<?php

declare(strict_types=1);

namespace App\Teaching;

use App\Channels\ChannelManager;
use App\Channels\Data\OutgoingMessage;
use App\Channels\Exceptions\ChannelException;
use App\Enums\BotMode;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Models\Bot;
use App\Models\Message;
use App\Models\TeachingRelay;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;

/**
 * Learning mode: the bot records everything and answers no client by itself.
 *
 * A private message of a client goes to the teaching group; the client is told once that a
 * specialist will answer. A teacher answers by replying to the bot's message there, and the
 * bot passes the answer on. In groups the bot only records. Our own employees still get
 * answers in private, so they can try the bot.
 */
final class LearningMode
{
    public function __construct(private readonly ChannelManager $channels) {}

    /**
     * What this message means for learning, decided before the model would be asked:
     * "answer" (a teacher's reply to pass on), "question" (a client's private message),
     * "silent" (only recorded) or null (not our business: handle as usual).
     */
    public function role(Bot $bot, Message $message, ?string $replyToMessageId): ?string
    {
        $conversation = $message->conversation;

        if ($conversation === null || $conversation->isSandbox()) {
            return null;
        }

        // A reply in the teaching group to a question the bot put there works in either mode.
        if ($replyToMessageId !== null && $this->isTeachingChat($bot, (string) $conversation->external_chat_id)
            && $this->relayFor($bot, (string) $conversation->external_chat_id, $replyToMessageId) !== null) {
            return 'answer';
        }

        if ($bot->mode !== BotMode::Learning) {
            return null;
        }

        if ($conversation->isGroup()) {
            // Recorded, never answered. A message nobody waits on needs nothing more.
            return $message->status === MessageStatus::Pending ? 'silent' : null;
        }

        return $message->contact?->isStaff() ? null : 'question';
    }

    /**
     * The message will not be answered by the model.
     */
    public function quiet(Message $message): void
    {
        if (in_array($message->status, [MessageStatus::Pending, MessageStatus::Processing], true)) {
            $message->update(['status' => MessageStatus::Skipped]);
        }
    }

    /**
     * A client's private message: put it before the teachers and tell the client it was passed on.
     */
    public function passQuestion(Bot $bot, Message $message): bool
    {
        $conversation = $message->conversation;
        $teachers = $this->teachersChat($bot);

        if ($conversation === null || $teachers === null) {
            Log::warning('Learning mode: no teaching group is set, the question stays unanswered', ['message' => $message->id]);

            return false;
        }

        $channel = $this->channels->for($bot);
        $who = $message->contact?->displayName() ?? '—';
        $text = implode("\n", [
            __('Question from :name (from_id :id):', ['name' => $who, 'id' => (string) ($message->contact?->external_id ?? '—')]),
            $message->displayText(),
            '',
            __('Reply to this message, and the bot will pass your answer to the person.'),
        ]);

        try {
            // A recording, a photo or a file is shown to the teachers as it is; the text below carries the reply.
            if ($message->text() === '' && filled($message->external_message_id)) {
                $channel->forward($bot, (string) $conversation->external_chat_id, (string) $message->external_message_id, $teachers);
            }

            $sent = $channel->send($bot, new OutgoingMessage(chatId: $teachers, text: $text));
        } catch (ChannelException $exception) {
            Log::warning('Learning mode: the question could not be passed to the teachers', ['message' => $message->id, 'error' => $exception->getMessage()]);

            return false;
        }

        TeachingRelay::create([
            'workspace_id' => $bot->workspace_id,
            'bot_id' => $bot->id,
            'conversation_id' => $conversation->id,
            'message_id' => $message->id,
            'teaching_chat_id' => $teachers,
            'teaching_message_id' => $sent->externalMessageId,
        ]);

        $this->tellTheClient($bot, $message);

        return true;
    }

    /**
     * A teacher replied to a question: the bot passes the answer to the person who asked.
     */
    public function passAnswer(Bot $bot, Message $answer, string $replyToMessageId): bool
    {
        $relay = $this->relayFor($bot, (string) $answer->conversation?->external_chat_id, $replyToMessageId);
        $text = trim($answer->text());

        if ($relay === null || $relay->conversation === null) {
            return false;
        }

        $channel = $this->channels->for($bot);
        $say = function (string $line) use ($channel, $bot, $answer): void {
            try {
                $channel->send($bot, new OutgoingMessage(
                    chatId: (string) $answer->conversation->external_chat_id,
                    text: $line,
                    replyToMessageId: $answer->external_message_id,
                ));
            } catch (ChannelException) {
                // Telling the teacher is a courtesy.
            }
        };

        if (! $answer->contact?->isStaff()) {
            $say(__('Only our employees can answer for the bot. Ask an admin to mark you as our employee.'));

            return false;
        }

        if ($text === '') {
            $say(__('The bot can pass on text only. Write the answer as text.'));

            return false;
        }

        try {
            $sent = $channel->send($bot, new OutgoingMessage(chatId: (string) $relay->conversation->external_chat_id, text: $text));
        } catch (ChannelException $exception) {
            Log::warning('Learning mode: the answer could not be delivered', ['relay' => $relay->id, 'error' => $exception->getMessage()]);
            $say(__('The answer was not delivered: Telegram refused it.'));

            return false;
        }

        $saved = Message::create([
            'workspace_id' => $relay->workspace_id,
            'bot_id' => $relay->bot_id,
            'conversation_id' => $relay->conversation_id,
            'role' => MessageRole::Assistant,
            'content' => Message::textContent($text),
            'external_message_id' => $sent->externalMessageId,
            'status' => MessageStatus::Sent,
        ]);

        // A question can be answered more than once; the first answer is the one remembered.
        if ($relay->answered_at === null) {
            $relay->update(['answered_at' => now(), 'answered_by_contact_id' => $answer->contact_id, 'answer_message_id' => $saved->id]);
        }

        $say(__('Passed on.'));

        return true;
    }

    /**
     * "A specialist will answer", once per quiet period, so a person who writes five messages gets one line.
     */
    private function tellTheClient(Bot $bot, Message $message): void
    {
        $conversation = $message->conversation;
        $minutes = (int) config('bots.learning.notice_minutes');

        if ($minutes <= 0 || ! Cache::add('learning:notice:'.$conversation->id, true, now()->addMinutes($minutes))) {
            return;
        }

        $code = strtolower(substr((string) $message->contact?->language_code, 0, 2));
        $locale = in_array($code, ['uz', 'ru', 'en'], true) ? $code : (string) config('app.locale');
        $text = __('Your message is passed to a specialist. We will answer you soon.', [], $locale);

        try {
            $sent = $this->channels->for($bot)->send($bot, new OutgoingMessage(chatId: (string) $conversation->external_chat_id, text: $text));
        } catch (ChannelException $exception) {
            Log::warning('Learning mode: the client could not be told', ['message' => $message->id, 'error' => $exception->getMessage()]);

            return;
        }

        Message::create([
            'workspace_id' => $message->workspace_id,
            'bot_id' => $message->bot_id,
            'conversation_id' => $message->conversation_id,
            'role' => MessageRole::Assistant,
            'content' => Message::textContent($text),
            'external_message_id' => $sent->externalMessageId,
            'status' => MessageStatus::Sent,
        ]);
    }

    private function relayFor(Bot $bot, string $chatId, string $teachingMessageId): ?TeachingRelay
    {
        return TeachingRelay::where('bot_id', $bot->id)
            ->where('teaching_chat_id', $chatId)
            ->where('teaching_message_id', $teachingMessageId)
            ->with('conversation')
            ->first();
    }

    private function isTeachingChat(Bot $bot, string $chatId): bool
    {
        return $chatId !== '' && in_array($chatId, array_filter([(string) $bot->teaching_chat_id, (string) $bot->handoff_chat_id]), true);
    }

    /**
     * The teaching group of the bot; while none is set, the operators' group stands in.
     */
    private function teachersChat(Bot $bot): ?string
    {
        $chat = trim((string) ($bot->teaching_chat_id ?: $bot->handoff_chat_id));

        return $chat === '' ? null : $chat;
    }
}
