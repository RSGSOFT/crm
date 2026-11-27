<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\ConversationSource;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Jobs\ProcessIncomingMessage;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Builder;

class BotsRecoverStuck extends Command
{
    protected $signature = 'bots:recover-stuck';

    protected $description = 'Queue incoming messages that got no reply in time; give up on very old ones';

    public function handle(): int
    {
        $stuckBefore = now()->subSeconds((int) config('bots.recovery.stuck_after'));
        $giveUpBefore = now()->subSeconds((int) config('bots.recovery.give_up_after'));

        $givenUp = $this->waiting()
            ->where('created_at', '<', $giveUpBefore)
            ->update(['status' => MessageStatus::Failed, 'error' => 'No reply within the allowed time.']);

        // A run that died mid-answer leaves its messages in "processing".
        $this->waiting()
            ->where('status', MessageStatus::Processing)
            ->where('processing_started_at', '<', $stuckBefore)
            ->update(['status' => MessageStatus::Pending]);

        $stuck = $this->waiting()
            ->where('status', MessageStatus::Pending)
            ->where('created_at', '<', $stuckBefore)
            ->where(fn (Builder $query) => $query->whereNull('queued_at')->orWhere('queued_at', '<', $stuckBefore))
            ->orderBy('id')
            ->get(['id', 'conversation_id']);

        Message::whereIn('id', $stuck->modelKeys())->update(['queued_at' => now()]);

        // One job per conversation: the job answers every waiting message of that conversation.
        $jobs = $stuck->unique('conversation_id');
        $jobs->each(fn (Message $message) => ProcessIncomingMessage::dispatch($message->id));

        $this->line("Queued: {$jobs->count()}, gave up: {$givenUp}");

        return self::SUCCESS;
    }

    private function waiting(): Builder
    {
        return Message::query()
            ->where('role', MessageRole::User)
            ->whereIn('status', [MessageStatus::Pending, MessageStatus::Processing])
            // Test and check conversations are answered in place; they have no channel to answer in.
            ->whereNotIn('conversation_id', Conversation::query()->select('id')->where('source', '!=', ConversationSource::Live));
    }
}
