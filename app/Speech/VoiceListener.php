<?php

declare(strict_types=1);

namespace App\Speech;

use App\Channels\ChannelManager;
use App\Channels\Data\OutgoingMessage;
use App\Enums\ChatPurpose;
use App\Models\Bot;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Writes the text of a voice message into the message itself, once.
 *
 * Whatever happens, the message stays answerable: a recording that was not
 * turned into text is shown to the model as "[voice message]".
 *
 * In our own groups the text is also written into the chat, as a reply to the recording,
 * so colleagues read it without listening.
 */
final class VoiceListener
{
    public function __construct(
        private readonly SpeechToText $speech,
        private readonly ChannelManager $channels,
    ) {}

    /**
     * True when voice messages of this chat are turned into text.
     */
    public function listensTo(Conversation $conversation): bool
    {
        return ! $conversation->isSandbox() && $conversation->listensToVoice() && $this->speech->isConfigured();
    }

    /**
     * @param  float  $secondsAllowed  time this call may take in total
     * @param  bool  $retry  also try again the recordings whose transcription failed for a passing reason
     */
    public function hear(Bot $bot, Conversation $conversation, Message $message, float $secondsAllowed, bool $retry = false): void
    {
        $waiting = fn (array $block): bool => Message::isUnheardVoice($block) || ($retry && Message::isRetryableVoice($block));

        if (! $this->listensTo($conversation) || ! collect($message->content ?? [])->contains($waiting)) {
            return;
        }

        $startedAt = microtime(true);
        $content = $message->content ?? [];

        foreach ($content as $index => $block) {
            if (! $waiting($block)) {
                continue;
            }

            $left = (int) floor($secondsAllowed - (microtime(true) - $startedAt));

            if ($left < 2) {
                // Out of time: the recording stays unheard and a later run may try again.
                break;
            }

            unset($block['transcript_error']);
            $content[$index] = $this->heard($bot, $block, min($left, (int) config('bots.voice.timeout')));

            if ($this->showsTextIn($conversation) && filled($content[$index]['transcript'] ?? null)) {
                $content[$index]['transcript_shown'] = $this->show($bot, $conversation, $message, $content[$index]);
            }
        }

        $message->update(['content' => $content]);
    }

    /**
     * Our own groups: the text of a recording is written under it. Never in a chat with a client.
     */
    private function showsTextIn(Conversation $conversation): bool
    {
        return (bool) config('bots.voice.show_in_our_chats')
            && $conversation->isGroup()
            && in_array($conversation->purpose, [ChatPurpose::Operators, ChatPurpose::Management, ChatPurpose::Accounting, ChatPurpose::Internal, ChatPurpose::Teaching], true);
    }

    /**
     * Writes the text into the chat as a reply to the recording. Once, best effort: the text is in the CRM anyway.
     *
     * @param  array<string, mixed>  $block
     */
    private function show(Bot $bot, Conversation $conversation, Message $message, array $block): bool
    {
        if (blank($message->external_message_id)) {
            return false;
        }

        $mark = str_starts_with((string) ($block['mime'] ?? ''), 'video/') ? '🎬' : '🎤';

        try {
            $this->channels->for($bot)->send($bot, new OutgoingMessage(
                chatId: (string) $conversation->external_chat_id,
                text: $mark.' '.mb_substr((string) $block['transcript'], 0, (int) config('bots.voice.show_characters')),
                replyToMessageId: (string) $message->external_message_id,
            ));

            return true;
        } catch (Throwable $exception) {
            Log::warning('Could not write the text of a recording into the chat', ['message' => $message->id, 'error' => $exception->getMessage()]);

            return false;
        }
    }

    /**
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>
     */
    private function heard(Bot $bot, array $block, int $timeout): array
    {
        // The shortest and the longest recording an admin allows, separately for voice and video.
        $refusal = VoiceLimits::refusal((int) $bot->workspace_id, $block);

        if ($refusal !== null) {
            return $block + ['transcript_error' => $refusal];
        }

        if ((int) ($block['size'] ?? 0) > (int) config('bots.voice.max_bytes')) {
            return $block + ['transcript_error' => 'too long'];
        }

        try {
            $file = $this->channels->for($bot)->downloadFile($bot, (string) $block['file_id']);

            if ($file->contents === '' || strlen($file->contents) > (int) config('bots.voice.max_bytes')) {
                return $block + ['transcript_error' => 'empty or too large'];
            }

            $transcript = $this->speech->transcribe(
                $file->contents,
                (string) config('bots.voice.language'),
                $timeout,
                filled($block['unique_id'] ?? null) ? 'voice-'.$block['unique_id'] : null,
                // A video or an audio file goes under its own name and type; a voice message is Telegram's OGG.
                filled($block['name'] ?? null) ? (string) $block['name'] : 'voice.ogg',
                filled($block['mime'] ?? null) ? (string) $block['mime'] : 'audio/ogg',
            );
        } catch (Throwable $exception) {
            report($exception);

            // A passing failure: counted, so the scheduled task may try this recording again a few times.
            return ['transcript_error' => mb_substr($exception->getMessage(), 0, 200), 'transcript_attempts' => (int) ($block['transcript_attempts'] ?? 0) + 1] + $block;
        }

        if ($transcript->text === '') {
            return $block + ['transcript_error' => 'no speech'];
        }

        return $block + ['transcript' => $transcript->text, 'transcript_language' => $transcript->language];
    }
}
