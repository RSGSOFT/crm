<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\Message;
use App\Vision\ImageReader;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Reads the pictures of a client's message after the webhook has answered: the model is asked, so it must not hold the webhook.
 */
class ReadImageMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $messageId) {}

    public function handle(ImageReader $reader): void
    {
        $message = Message::with(['bot', 'conversation'])->find($this->messageId);

        if ($message === null || $message->bot === null || ! $message->bot->is_active || ! $reader->shouldRead($message)) {
            return;
        }

        // Once per message, whatever happens: every reading is a paid call.
        if (! Cache::add('image:read:'.$message->id, true, now()->addDay())) {
            return;
        }

        try {
            $reader->read($message->bot, $message);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
