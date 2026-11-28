<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Crm\NewTicketCommand;
use App\Models\Message;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Runs "/newticket" after the webhook has answered: the model is asked, so it must not hold the webhook.
 */
class StartTicketsFromCommand implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(
        public readonly int $messageId,
        public readonly ?string $replyToMessageId = null,
    ) {}

    public function handle(NewTicketCommand $command): void
    {
        $message = Message::with(['bot', 'conversation', 'contact'])->find($this->messageId);

        if ($message === null || $message->bot === null || ! $message->bot->is_active || ! $command->matches($message)) {
            return;
        }

        // Once per command, whatever happens.
        if (! Cache::add('newticket:handled:'.$message->id, true, now()->addDay())) {
            return;
        }

        try {
            $command->handle($message->bot, $message, $this->replyToMessageId);
        } catch (Throwable $exception) {
            report($exception);
        }
    }
}
