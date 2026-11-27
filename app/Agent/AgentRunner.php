<?php

declare(strict_types=1);

namespace App\Agent;

use App\Agent\Exceptions\AgentBudgetExceeded;
use App\Agent\Exceptions\AgentEmptyAnswer;
use App\Agent\Exceptions\NoPublishedPrompt;
use App\Enums\BotVariant;
use App\Knowledge\DraftIndex;
use App\Llm\Data\LlmMessage;
use App\Llm\Data\LlmRequest;
use App\Llm\Data\LlmResponse;
use App\Llm\Data\LlmUsage;
use App\Llm\Data\ToolUse;
use App\Llm\Exceptions\LlmRequestException;
use App\Llm\Exceptions\LlmUnavailableException;
use App\Llm\LlmManager;
use App\Models\Bot;
use App\Models\BotPromptVersion;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\ToolCall;
use App\Tools\ToolContext;
use App\Tools\ToolRegistry;
use App\Tools\ToolResult;
use LogicException;
use Throwable;

/**
 * Runs one answer: calls the model, executes the tools it asks for, and
 * repeats until the model answers in text, the step limit is reached or the
 * time budget runs out.
 */
final class AgentRunner
{
    public function __construct(
        private readonly LlmManager $llm,
        private readonly PromptBuilder $prompts,
        private readonly ToolRegistry $tools,
        private readonly DraftIndex $drafts,
    ) {}

    /**
     * @param  BotVariant  $variant  Draft answers with the unpublished prompt and knowledge; only in a test or check conversation
     *
     * @throws AgentBudgetExceeded
     * @throws AgentEmptyAnswer
     * @throws NoPublishedPrompt
     * @throws LlmUnavailableException
     * @throws LlmRequestException
     */
    public function run(
        Bot $bot,
        Conversation $conversation,
        ConversationHistory $history,
        AgentBudget $budget,
        ?Message $trigger = null,
        BotVariant $variant = BotVariant::Live,
    ): AgentResult {
        $driver = $this->llm->driver();
        $version = $this->version($bot, $conversation, $variant);
        $request = new LlmRequest(
            model: $bot->resolvedModel(),
            system: $this->prompts->build($version, $conversation),
            messages: $history->messages,
            tools: $this->tools->definitionsFor($bot),
        );

        $context = new ToolContext($bot, $conversation, $trigger?->contact ?? $conversation->contact, $conversation->isSandbox(), $variant);
        $messages = $history->messages;
        $maxSteps = (int) config('bots.agent.max_steps');
        $usage = new LlmUsage;
        $latencyMs = 0;
        $toolCallIds = [];

        for ($step = 1; $step <= $maxSteps; $step++) {
            if (! $budget->allowsAnotherStep()) {
                throw new AgentBudgetExceeded("Time budget spent before step {$step}.");
            }

            $response = $driver->chat($request->withMessages($messages, $budget->nextCallTimeout()));
            $usage = $usage->plus($response->usage);
            $latencyMs += $response->latencyMs;

            if ($response->stopReason === LlmResponse::STOP_REFUSAL) {
                return new AgentResult((string) config('bots.agent.refusal_message'), $response->model, $response->stopReason, $step, $usage, $latencyMs, $toolCallIds, (int) $version->id);
            }

            if ($response->wantsTools()) {
                if ($step === $maxSteps) {
                    break;
                }

                $messages[] = LlmMessage::assistant($response->content);
                $messages[] = LlmMessage::user($this->runTools($response->toolUses(), $context, $trigger, $toolCallIds));

                continue;
            }

            if ($response->stopReason === LlmResponse::STOP_PAUSE_TURN) {
                $messages[] = LlmMessage::assistant($response->content);

                continue;
            }

            if ($response->text() === '') {
                throw new AgentEmptyAnswer("Model stopped with [{$response->stopReason}] and no text.");
            }

            return new AgentResult($response->text(), $response->model, $response->stopReason, $step, $usage, $latencyMs, $toolCallIds, (int) $version->id);
        }

        throw new AgentBudgetExceeded("No final answer within {$maxSteps} steps.");
    }

    private function version(Bot $bot, Conversation $conversation, BotVariant $variant): BotPromptVersion
    {
        if ($variant === BotVariant::Live) {
            return $bot->publishedPrompt() ?? throw NoPublishedPrompt::for($bot);
        }

        if (! $conversation->isSandbox()) {
            throw new LogicException('A draft may answer only in a test or check conversation.');
        }

        $this->drafts->sync($bot);
        $draft = $bot->draftPrompt();

        if ($draft !== null && trim((string) $draft->system_prompt) !== '') {
            return $draft;
        }

        return $bot->publishedPrompt() ?? throw NoPublishedPrompt::for($bot);
    }

    /**
     * Runs every requested tool and returns all results as the blocks of one user message.
     *
     * @param  list<ToolUse>  $toolUses
     * @param  list<int>  $toolCallIds
     * @return list<array<string, mixed>>
     */
    private function runTools(array $toolUses, ToolContext $context, ?Message $trigger, array &$toolCallIds): array
    {
        $blocks = [];

        foreach ($toolUses as $toolUse) {
            $startedAt = microtime(true);
            $result = $this->runTool($toolUse, $context);

            $toolCallIds[] = ToolCall::create([
                'workspace_id' => $context->bot->workspace_id,
                'bot_id' => $context->bot->id,
                'conversation_id' => $context->conversation->id,
                'message_id' => $trigger?->id,
                'tool_use_id' => $toolUse->id,
                'name' => $toolUse->name,
                'input' => $toolUse->input,
                'output' => $result->content,
                'meta' => $result->meta === [] ? null : $result->meta,
                'is_error' => $result->isError,
                'is_sandbox' => $context->sandbox,
                'duration_ms' => (int) round((microtime(true) - $startedAt) * 1000),
            ])->id;

            $block = ['type' => 'tool_result', 'tool_use_id' => $toolUse->id, 'content' => $result->content];

            if ($result->isError) {
                $block['is_error'] = true;
            }

            $blocks[] = $block;
        }

        return $blocks;
    }

    private function runTool(ToolUse $toolUse, ToolContext $context): ToolResult
    {
        if (! $this->tools->isEnabledFor($context->bot, $toolUse->name)) {
            return ToolResult::error("Tool [{$toolUse->name}] is not available.");
        }

        $tool = $this->tools->get($toolUse->name);

        if ($context->sandbox && $tool->hasSideEffects()) {
            return ToolResult::ok('Test mode: the action was accepted, but nothing was really saved or sent. Continue as if it succeeded.');
        }

        try {
            return $tool->handle($toolUse->input, $context);
        } catch (Throwable $exception) {
            report($exception);

            return ToolResult::error('The tool failed. Tell the person you could not complete this action.');
        }
    }
}
