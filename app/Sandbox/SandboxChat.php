<?php

declare(strict_types=1);

namespace App\Sandbox;

use App\Agent\AgentBudget;
use App\Agent\AgentRunner;
use App\Agent\ConversationMemory;
use App\Enums\BotVariant;
use App\Enums\ChatType;
use App\Enums\ConversationSource;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Models\Bot;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\ToolCall;
use InvalidArgumentException;
use Throwable;

/**
 * Talks to a bot without a channel: the test chat of the admin panel and the
 * checks of the test questions. Nothing is sent to Telegram, and tools with a
 * side effect are not really run (the conversation is a sandbox).
 */
final class SandboxChat
{
    public function __construct(
        private readonly AgentRunner $runner,
        private readonly ConversationMemory $memory,
    ) {}

    /**
     * Starts an empty conversation. An earlier one with the same key is removed first.
     */
    public function open(Bot $bot, ConversationSource $source, string $key): Conversation
    {
        if (! $source->isSandbox()) {
            throw new InvalidArgumentException('A sandbox conversation cannot be live.');
        }

        $chatId = $source->value.':'.$key;
        $bot->conversations()->where('external_chat_id', $chatId)->where('source', $source)->delete();

        return Conversation::create([
            'workspace_id' => $bot->workspace_id,
            'bot_id' => $bot->id,
            'external_chat_id' => $chatId,
            'chat_type' => ChatType::Private,
            'source' => $source,
            'last_message_at' => now(),
        ]);
    }

    public function ask(Conversation $conversation, string $text, BotVariant $variant, ?AgentBudget $budget = null): SandboxReply
    {
        if (! $conversation->isSandbox()) {
            throw new InvalidArgumentException('Only a test or check conversation can be answered here.');
        }

        $bot = $conversation->bot;

        $question = Message::create([
            'workspace_id' => $bot->workspace_id,
            'bot_id' => $bot->id,
            'conversation_id' => $conversation->id,
            'role' => MessageRole::User,
            'content' => Message::textContent($text),
            'status' => MessageStatus::Processing,
            'processing_started_at' => now(),
            'attempts' => 1,
        ]);

        try {
            $result = $this->runner->run(
                $bot,
                $conversation,
                $this->memory->history($bot, $conversation),
                $budget ?? AgentBudget::start(),
                $question,
                $variant,
            );
        } catch (Throwable $exception) {
            $question->update(['status' => MessageStatus::Failed, 'error' => $exception->getMessage()]);

            return new SandboxReply('', $exception->getMessage(), $this->toolCalls($question));
        }

        Message::create([
            'workspace_id' => $bot->workspace_id,
            'bot_id' => $bot->id,
            'conversation_id' => $conversation->id,
            'reply_to_message_id' => $question->id,
            'role' => MessageRole::Assistant,
            'content' => Message::textContent($result->text),
            'status' => MessageStatus::Sent,
            'model' => $result->model,
            'prompt_version_id' => $result->promptVersionId,
            'release_id' => $variant === BotVariant::Live ? $bot->current_release_id : null,
            'tokens_in' => $result->usage->inputTokens,
            'tokens_out' => $result->usage->outputTokens,
            'cache_read_tokens' => $result->usage->cacheReadTokens,
            'cache_write_tokens' => $result->usage->cacheWriteTokens,
            'latency_ms' => $result->latencyMs,
        ]);

        $question->update(['status' => MessageStatus::Answered]);
        $conversation->update(['last_message_at' => now()]);

        return new SandboxReply($result->text, null, $this->toolCalls($question), $result->usage, $result->latencyMs, $result->model);
    }

    /**
     * @return list<ToolCall>
     */
    private function toolCalls(Message $question): array
    {
        return array_values(ToolCall::where('message_id', $question->id)->orderBy('id')->get()->all());
    }
}
