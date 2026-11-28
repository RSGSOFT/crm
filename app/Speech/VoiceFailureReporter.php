<?php

declare(strict_types=1);

namespace App\Speech;

use App\Channels\ChannelManager;
use App\Channels\Data\OutgoingMessage;
use App\Channels\Exceptions\ChannelException;
use App\Models\Message;
use Illuminate\Support\Facades\Log;

/**
 * When a recording could not be turned into text after every attempt (no
 * credit left, the service is down), the administrator gets the recording
 * itself and the answer of the service, so a person can listen to it.
 */
final class VoiceFailureReporter
{
    public function __construct(private readonly ChannelManager $channels) {}

    /**
     * Reports each recording of the message that has used up its attempts. Once per recording.
     *
     * @return bool whether something was sent
     */
    public function report(Message $message): bool
    {
        $bot = $message->bot;
        $conversation = $message->conversation;
        $adminChat = $this->adminChat($message);
        $content = $message->content ?? [];
        $sent = false;

        if ($bot === null || $conversation === null) {
            return false;
        }

        foreach ($content as $index => $block) {
            if (! is_array($block) || ! $this->gaveUp($block)) {
                continue;
            }

            // Marked whatever happens next: a chat that cannot be reached must not be tried every minute.
            $content[$index]['transcript_reported'] = true;

            if ($adminChat === null) {
                Log::warning('A voice message was not turned into text and no administrator chat is set', ['message' => $message->id, 'error' => $block['transcript_error']]);

                continue;
            }

            try {
                $channel = $this->channels->for($bot);

                if (filled($message->external_message_id)) {
                    $channel->forward($bot, (string) $conversation->external_chat_id, (string) $message->external_message_id, $adminChat);
                }

                $channel->send($bot, new OutgoingMessage(chatId: $adminChat, text: implode("\n", [
                    __('A voice message could not be turned into text after :count attempts.', ['count' => (int) $block['transcript_attempts']]),
                    __('Chat: :chat', ['chat' => trim((string) $conversation->title) !== '' ? (string) $conversation->title : (string) $conversation->external_chat_id]),
                    __('From: :name', ['name' => $message->contact?->displayName() ?? '—']),
                    __('Answer of the service: :error', ['error' => (string) $block['transcript_error']]),
                ])));

                $sent = true;
            } catch (ChannelException $exception) {
                Log::warning('Could not tell the administrator about a failed voice message', ['message' => $message->id, 'error' => $exception->getMessage()]);
            }
        }

        $message->update(['content' => $content]);

        return $sent;
    }

    /**
     * @param  array<string, mixed>  $block
     */
    private function gaveUp(array $block): bool
    {
        return ($block['type'] ?? null) === 'voice'
            && ! array_key_exists('transcript', $block)
            && array_key_exists('transcript_error', $block)
            && (int) ($block['transcript_attempts'] ?? 0) >= (int) config('bots.voice.tries')
            && empty($block['transcript_reported']);
    }

    /**
     * The administrator's chat from .env, otherwise the operators' chat of the bot.
     */
    private function adminChat(Message $message): ?string
    {
        $chat = trim((string) (config('bots.admin.telegram_chat_id') ?: $message->bot?->handoff_chat_id));

        return $chat === '' ? null : $chat;
    }
}
