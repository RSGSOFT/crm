<?php

declare(strict_types=1);

namespace App\Speech;

use App\Channels\ChannelManager;
use App\Models\Bot;
use App\Models\Conversation;
use App\Models\Message;
use Throwable;

/**
 * Writes the text of a voice message into the message itself, once.
 *
 * Whatever happens, the message stays answerable: a recording that was not
 * turned into text is shown to the model as "[voice message]".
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
        }

        $message->update(['content' => $content]);
    }

    /**
     * @param  array<string, mixed>  $block
     * @return array<string, mixed>
     */
    private function heard(Bot $bot, array $block, int $timeout): array
    {
        if ((int) ($block['duration'] ?? 0) > (int) config('bots.voice.max_seconds')
            || (int) ($block['size'] ?? 0) > (int) config('bots.voice.max_bytes')) {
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
