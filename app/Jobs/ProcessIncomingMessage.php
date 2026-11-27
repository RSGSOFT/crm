<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Agent\AgentBudget;
use App\Agent\AgentRunner;
use App\Agent\ConversationMemory;
use App\Agent\Exceptions\AgentBudgetExceeded;
use App\Agent\Exceptions\AgentEmptyAnswer;
use App\Channels\Channel;
use App\Channels\ChannelManager;
use App\Channels\Data\OutgoingMessage;
use App\Channels\Exceptions\ChannelException;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Llm\Exceptions\LlmUnavailableException;
use App\Models\Bot;
use App\Models\Conversation;
use App\Models\Message;
use App\Speech\VoiceListener;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Answers the waiting messages of one conversation.
 *
 * Runs right after the webhook response and, as a fallback, from the queue.
 * It never throws: every outcome is written to the messages table, and
 * `bots:recover-stuck` picks up whatever was left behind.
 */
class ProcessIncomingMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $messageId) {}

    public function handle(ChannelManager $channels, AgentRunner $runner, ConversationMemory $memory): void
    {
        $message = Message::with(['bot', 'conversation.contact'])->find($this->messageId);

        if ($message === null || $message->role !== MessageRole::User || ! $message->bot->is_active) {
            return;
        }

        $bot = $message->bot;
        $conversation = $message->conversation;

        if ($conversation->isSandbox()) {
            // Test and check conversations are answered in place and never reach a channel.
            return;
        }
        $lockSeconds = (int) config('bots.agent.lock_seconds');

        if (function_exists('set_time_limit')) {
            @set_time_limit($lockSeconds);
        }

        $lock = Cache::lock('conv:'.$conversation->id, $lockSeconds);

        if (! $lock->get()) {
            // Another run holds this conversation; it answers every waiting message before it lets go.
            return;
        }

        try {
            $budget = AgentBudget::start();
            $channel = $channels->for($bot);

            while ($this->hasPending($conversation)) {
                if (! $budget->allowsAnotherStep()) {
                    $this->queueNext($conversation);

                    break;
                }

                if (! $this->answer($bot, $conversation, $channel, $runner, $memory, $budget)) {
                    break;
                }
            }

            $memory->summarizeIfNeeded($bot, $conversation, $budget);
        } catch (Throwable $exception) {
            report($exception);
        } finally {
            $lock->release();
        }
    }

    /**
     * @return bool false when the run must stop (a failure was recorded)
     */
    private function answer(
        Bot $bot,
        Conversation $conversation,
        Channel $channel,
        AgentRunner $runner,
        ConversationMemory $memory,
        AgentBudget $budget,
    ): bool {
        $claimed = $this->claim($conversation);

        if ($claimed->isEmpty()) {
            return false;
        }

        $channel->sendTyping($bot, (string) $conversation->external_chat_id);
        $this->hearVoice($bot, $conversation, $claimed, $budget);
        $history = $memory->history($bot, $conversation);

        if ($history->isEmpty()) {
            $this->mark($claimed, MessageStatus::Skipped);

            return true;
        }

        try {
            $result = $runner->run($bot, $conversation, $history, $budget, $claimed->last());
        } catch (LlmUnavailableException|AgentBudgetExceeded|AgentEmptyAnswer $exception) {
            $this->retryLater($bot, $conversation, $channel, $claimed, $exception, notifyPerson: true);

            return false;
        } catch (Throwable $exception) {
            report($exception);
            $this->mark($claimed, MessageStatus::Failed, $exception->getMessage());

            return false;
        }

        try {
            $sent = $channel->send($bot, new OutgoingMessage(
                chatId: (string) $conversation->external_chat_id,
                text: $result->text,
                replyToMessageId: $conversation->isGroup() ? $claimed->last()->external_message_id : null,
            ));
        } catch (ChannelException $exception) {
            $this->retryLater($bot, $conversation, $channel, $claimed, $exception, notifyPerson: false);

            return false;
        }

        DB::transaction(function () use ($bot, $conversation, $claimed, $history, $result, $sent): void {
            Message::create([
                'workspace_id' => $bot->workspace_id,
                'bot_id' => $bot->id,
                'conversation_id' => $conversation->id,
                'reply_to_message_id' => $claimed->last()->id,
                'role' => MessageRole::Assistant,
                'content' => Message::textContent($result->text),
                'external_message_id' => $sent->externalMessageId,
                'status' => MessageStatus::Sent,
                'model' => $result->model,
                'prompt_version_id' => $result->promptVersionId,
                'release_id' => $bot->current_release_id,
                'tokens_in' => $result->usage->inputTokens,
                'tokens_out' => $result->usage->outputTokens,
                'cache_read_tokens' => $result->usage->cacheReadTokens,
                'cache_write_tokens' => $result->usage->cacheWriteTokens,
                'latency_ms' => $result->latencyMs,
            ]);

            // Everything the model saw is answered by this reply, including messages that arrived after the claim.
            $this->waiting($conversation)
                ->where('id', '<=', max((int) $history->lastMessageId, (int) $claimed->last()->id))
                ->update(['status' => MessageStatus::Answered, 'error' => null]);

            $conversation->update(['last_message_at' => now()]);
        });

        return true;
    }

    /**
     * Turn the voice messages being answered into text, leaving the model enough time to answer.
     * A recording that could not be heard reaches the model as "[voice message]".
     *
     * @param  Collection<int, Message>  $claimed
     */
    private function hearVoice(Bot $bot, Conversation $conversation, Collection $claimed, AgentBudget $budget): void
    {
        $voices = app(VoiceListener::class);

        foreach ($claimed as $message) {
            if (! $message->needsTranscript()) {
                continue;
            }

            try {
                $voices->hear($bot, $conversation, $message, $budget->remainingSeconds() - (float) config('bots.llm.claude.timeout'));
            } catch (Throwable $exception) {
                report($exception);
            }
        }
    }

    /**
     * Take every waiting message of the conversation for this run.
     *
     * @return Collection<int, Message>
     */
    private function claim(Conversation $conversation): Collection
    {
        $ids = $this->pending($conversation)->orderBy('id')->pluck('id');

        Message::whereIn('id', $ids)
            ->where('status', MessageStatus::Pending)
            ->update([
                'status' => MessageStatus::Processing,
                'processing_started_at' => now(),
                'attempts' => DB::raw('attempts + 1'),
            ]);

        return Message::whereIn('id', $ids)->where('status', MessageStatus::Processing)->orderBy('id')->get();
    }

    /**
     * @param  Collection<int, Message>  $claimed
     */
    private function retryLater(
        Bot $bot,
        Conversation $conversation,
        Channel $channel,
        Collection $claimed,
        Throwable $reason,
        bool $notifyPerson,
    ): void {
        $maxAttempts = (int) config('bots.queue.tries');
        [$exhausted, $retryable] = $claimed->partition(fn (Message $message): bool => $message->attempts >= $maxAttempts);

        $this->mark($exhausted, MessageStatus::Failed, $reason->getMessage());

        if ($retryable->isEmpty()) {
            report($reason);

            return;
        }

        if ($notifyPerson && $claimed->every(fn (Message $message): bool => $message->busy_notified_at === null)) {
            try {
                $channel->send($bot, new OutgoingMessage((string) $conversation->external_chat_id, (string) config('bots.agent.busy_message')));
                Message::whereIn('id', $claimed->modelKeys())->update(['busy_notified_at' => now()]);
            } catch (ChannelException $exception) {
                report($exception);
            }
        }

        Message::whereIn('id', $retryable->modelKeys())->update([
            'status' => MessageStatus::Pending,
            'queued_at' => now(),
            'error' => $reason->getMessage(),
        ]);

        self::dispatch($retryable->first()->id);
    }

    private function queueNext(Conversation $conversation): void
    {
        $next = $this->pending($conversation)->orderBy('id')->first();

        if ($next !== null) {
            $next->update(['queued_at' => now()]);
            self::dispatch($next->id);
        }
    }

    /**
     * @param  Collection<int, Message>  $messages
     */
    private function mark(Collection $messages, MessageStatus $status, ?string $error = null): void
    {
        if ($messages->isNotEmpty()) {
            Message::whereIn('id', $messages->modelKeys())->update(['status' => $status, 'error' => $error]);
        }
    }

    private function hasPending(Conversation $conversation): bool
    {
        return $this->pending($conversation)->exists();
    }

    private function pending(Conversation $conversation)
    {
        return $conversation->messages()->where('role', MessageRole::User)->where('status', MessageStatus::Pending);
    }

    private function waiting(Conversation $conversation)
    {
        return $conversation->messages()
            ->where('role', MessageRole::User)
            ->whereIn('status', [MessageStatus::Pending, MessageStatus::Processing]);
    }
}
