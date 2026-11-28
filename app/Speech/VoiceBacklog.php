<?php

declare(strict_types=1);

namespace App\Speech;

use App\Enums\MessageStatus;
use App\Models\Message;
use Throwable;

/**
 * The scheduled task for voice messages: once a minute it turns into text the
 * recordings nobody is waiting on (group talk kept as context) and tries again
 * the ones whose transcription failed for a passing reason. A recording that
 * failed every time is passed on to the administrator.
 *
 * A recording the bot is about to answer is heard inside the answer itself, not here.
 */
final class VoiceBacklog
{
    public function __construct(
        private readonly VoiceListener $voices,
        private readonly VoiceFailureReporter $failures,
    ) {}

    /**
     * @return int how many messages were worked on
     */
    public function hearWaiting(): int
    {
        if (! (bool) config('bots.voice.cron')) {
            return 0;
        }

        $startedAt = microtime(true);
        $budget = (float) config('bots.voice.cron_seconds');
        $done = 0;

        $messages = Message::query()
            // Pending and processing messages are being answered: the answer hears them itself.
            ->whereNotIn('status', [MessageStatus::Pending, MessageStatus::Processing])
            ->where('created_at', '>=', now()->subHours((int) config('bots.voice.cron_max_age_hours')))
            ->where('content', 'like', '%voice%')
            ->with(['bot', 'conversation'])
            ->orderBy('id')
            ->limit(200)
            ->get()
            ->filter(fn (Message $message): bool => collect($message->content ?? [])
                ->contains(fn (mixed $block): bool => is_array($block) && (Message::isUnheardVoice($block) || Message::isRetryableVoice($block))));

        foreach ($messages as $message) {
            $left = $budget - (microtime(true) - $startedAt);

            if ($left < 3) {
                break;
            }

            if ($message->bot === null || $message->conversation === null || ! $message->bot->is_active
                || ! $this->voices->listensTo($message->conversation)) {
                continue;
            }

            try {
                $this->voices->hear($message->bot, $message->conversation, $message, $left, retry: true);
                // Out of attempts: the administrator gets the recording and the answer of the service.
                $this->failures->report($message->loadMissing('contact'));
                $done++;
            } catch (Throwable $exception) {
                report($exception);
            }
        }

        return $done;
    }
}
