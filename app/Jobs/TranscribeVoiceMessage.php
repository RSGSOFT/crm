<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Enums\MessageStatus;
use App\Models\Message;
use App\Speech\VoiceListener;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Turns a voice message the bot does not answer (group talk kept as context) into text.
 * Voice messages the bot answers are heard inside ProcessIncomingMessage instead.
 */
class TranscribeVoiceMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $messageId) {}

    public function handle(VoiceListener $voices): void
    {
        $message = Message::with(['bot', 'conversation'])->find($this->messageId);

        if ($message === null || $message->status !== MessageStatus::Skipped || ! $message->bot->is_active) {
            return;
        }

        try {
            $voices->hear($message->bot, $message->conversation, $message, (float) config('bots.voice.timeout'));
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
