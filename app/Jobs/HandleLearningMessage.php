<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Message;
use App\Teaching\LearningMode;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Passes a question to the teachers, or a teacher's answer to the person, after the webhook has answered.
 */
class HandleLearningMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public readonly int $messageId,
        public readonly string $role,
        public readonly ?string $replyToMessageId = null,
    ) {}

    public function handle(LearningMode $learning): void
    {
        $message = Message::with(['bot', 'conversation', 'contact'])->find($this->messageId);

        if ($message === null || $message->bot === null || ! $message->bot->is_active) {
            return;
        }

        // Once per message, whatever happens: a question must not reach the teachers twice, nor an answer the client.
        if (! Cache::add('learning:handled:'.$message->id, true, now()->addDay())) {
            return;
        }

        try {
            match ($this->role) {
                'question' => $learning->passQuestion($message->bot, $message),
                'answer' => $this->replyToMessageId === null ? null : $learning->passAnswer($message->bot, $message, $this->replyToMessageId),
                default => null,
            };
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
