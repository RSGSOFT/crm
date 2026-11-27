<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Agent\AgentBudget;
use App\Agent\AgentResult;
use App\Agent\AgentRunner;
use App\Agent\ConversationHistory;
use App\Agent\Exceptions\AgentBudgetExceeded;
use App\Agent\Exceptions\AgentEmptyAnswer;
use App\Agent\Exceptions\NoPublishedPrompt;
use App\Llm\Data\LlmMessage;
use App\Models\Bot;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\ToolCall;
use App\Tools\BotTool;
use App\Tools\ToolContext;
use App\Tools\ToolRegistry;
use App\Tools\ToolResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\Support\FakesBotProviders;
use Tests\TestCase;

class AgentRunnerTest extends TestCase
{
    use FakesBotProviders;
    use RefreshDatabase;

    public function test_it_sends_the_three_prompt_layers_with_a_cache_breakpoint_after_the_bot_prompt(): void
    {
        $this->travelTo('2026-11-24 09:30:00');
        $this->fakeProviders([$this->claudeText('Здравствуйте!')]);
        $bot = Bot::factory()->withPublishedPrompt('You sell tea.')->create(['model' => 'claude-sonnet-5-5']);
        $contact = Contact::factory()->create(['bot_id' => $bot->id, 'first_name' => 'Aziz', 'last_name' => 'Karimov']);
        $conversation = Conversation::factory()->create([
            'bot_id' => $bot->id, 'contact_id' => $contact->id, 'summary' => 'Asked about green tea.',
        ]);

        $result = $this->runAgent($bot, $conversation, 'Привет');

        $this->assertSame('Здравствуйте!', $result->text);
        $this->assertSame(1, $result->steps);

        $request = $this->claudeRequests()[0];
        $this->assertSame('claude-sonnet-5-5', $request['model']);
        $this->assertSame(1024, $request['max_tokens']);
        $this->assertArrayNotHasKey('tools', $request);

        [$platform, $botPrompt, $dynamic] = $request['system'];
        $this->assertStringContainsString('Platform rules', $platform['text']);
        $this->assertArrayNotHasKey('cache_control', $platform);
        $this->assertSame('You sell tea.', $botPrompt['text']);
        $this->assertSame(['type' => 'ephemeral'], $botPrompt['cache_control']);
        $this->assertArrayNotHasKey('cache_control', $dynamic);
        $this->assertStringContainsString('2026-11-24 14:30 (Tuesday', $dynamic['text']);
        $this->assertStringContainsString('Aziz Karimov', $dynamic['text']);
        $this->assertStringContainsString('Asked about green tea.', $dynamic['text']);

        Http::assertSent(fn ($request): bool => $request->hasHeader('anthropic-version', '2023-06-01')
            && $request->hasHeader('x-api-key'));
    }

    public function test_it_runs_the_requested_tool_and_feeds_the_result_back(): void
    {
        $this->fakeProviders([
            $this->claudeToolUse('order_status', ['order' => 'A-17']),
            $this->claudeText('Заказ A-17 уже в пути.'),
        ]);
        $this->registerOrderStatusTool();
        $bot = Bot::factory()->withPublishedPrompt()->create(['enabled_tools' => ['order_status']]);
        $conversation = Conversation::factory()->create(['bot_id' => $bot->id]);

        $result = $this->runAgent($bot, $conversation, 'Где мой заказ A-17?');

        $this->assertSame('Заказ A-17 уже в пути.', $result->text);
        $this->assertSame(2, $result->steps);
        $this->assertSame(220, $result->usage->inputTokens);

        [$first, $second] = $this->claudeRequests();
        $this->assertSame('order_status', $first['tools'][0]['name']);
        $this->assertSame(['type' => 'ephemeral'], $first['tools'][0]['cache_control']);
        $this->assertSame($first['tools'], $second['tools']);
        $this->assertSame($first['system'], $second['system']);

        $this->assertSame('assistant', $second['messages'][1]['role']);
        $this->assertSame(
            [['type' => 'thinking', 'thinking' => '', 'signature' => 'sig'], ['type' => 'tool_use', 'id' => 'toolu_1', 'name' => 'order_status', 'input' => ['order' => 'A-17']]],
            $second['messages'][1]['content'],
        );
        $this->assertSame(
            [['type' => 'tool_result', 'tool_use_id' => 'toolu_1', 'content' => 'Order A-17: in transit']],
            $second['messages'][2]['content'],
        );

        $call = ToolCall::sole();
        $this->assertSame('order_status', $call->name);
        $this->assertSame(['order' => 'A-17'], $call->input);
        $this->assertSame('Order A-17: in transit', $call->output);
        $this->assertFalse($call->is_error);
    }

    public function test_a_tool_the_bot_has_not_enabled_is_refused(): void
    {
        $this->fakeProviders([
            $this->claudeToolUse('order_status', ['order' => 'A-17']),
            $this->claudeText('Не могу проверить заказ.'),
        ]);
        $this->registerOrderStatusTool();
        $bot = Bot::factory()->withPublishedPrompt()->create(['enabled_tools' => []]);

        $this->runAgent($bot, Conversation::factory()->create(['bot_id' => $bot->id]), 'Где заказ?');

        $toolResult = $this->claudeRequests()[1]['messages'][2]['content'][0];
        $this->assertTrue($toolResult['is_error']);
        $this->assertTrue(ToolCall::sole()->is_error);
    }

    public function test_a_tool_that_throws_becomes_an_error_result_not_a_crash(): void
    {
        $this->fakeProviders([$this->claudeToolUse('order_status', ['order' => 'BOOM']), $this->claudeText('Не получилось.')]);
        $this->registerOrderStatusTool();
        $bot = Bot::factory()->withPublishedPrompt()->create(['enabled_tools' => ['order_status']]);

        $result = $this->runAgent($bot, Conversation::factory()->create(['bot_id' => $bot->id]), 'Где заказ?');

        $this->assertSame('Не получилось.', $result->text);
        $this->assertTrue($this->claudeRequests()[1]['messages'][2]['content'][0]['is_error']);
    }

    public function test_it_stops_at_the_step_limit_without_running_the_last_tool_request(): void
    {
        config(['bots.agent.max_steps' => 2]);
        $this->fakeProviders([
            $this->claudeToolUse('order_status', ['order' => 'A-1'], 'toolu_1'),
            $this->claudeToolUse('order_status', ['order' => 'A-2'], 'toolu_2'),
        ]);
        $this->registerOrderStatusTool();
        $bot = Bot::factory()->withPublishedPrompt()->create(['enabled_tools' => ['order_status']]);

        try {
            $this->runAgent($bot, Conversation::factory()->create(['bot_id' => $bot->id]), 'Где заказы?');
            $this->fail('Expected the step limit to stop the run.');
        } catch (AgentBudgetExceeded) {
            $this->assertCount(2, $this->claudeRequests());
            $this->assertSame(1, ToolCall::count());
        }
    }

    public function test_it_does_not_call_the_model_when_the_time_budget_is_spent(): void
    {
        $this->fakeProviders([$this->claudeText('Поздно')]);
        $bot = Bot::factory()->withPublishedPrompt()->create();

        try {
            $this->runAgent($bot, Conversation::factory()->create(['bot_id' => $bot->id]), 'Привет', AgentBudget::start(0));
            $this->fail('Expected the budget to stop the run.');
        } catch (AgentBudgetExceeded) {
            Http::assertNothingSent();
        }
    }

    public function test_the_call_timeout_is_cut_to_the_remaining_budget(): void
    {
        $budget = AgentBudget::start(12);

        $this->assertLessThanOrEqual(12, $budget->nextCallTimeout());
        $this->assertGreaterThanOrEqual(11, $budget->nextCallTimeout());
        $this->assertSame(25, AgentBudget::start(45)->nextCallTimeout());
    }

    public function test_a_refusal_is_answered_with_the_configured_message(): void
    {
        $this->fakeProviders([$this->claudeText('', 'refusal')]);
        $bot = Bot::factory()->withPublishedPrompt()->create();

        $result = $this->runAgent($bot, Conversation::factory()->create(['bot_id' => $bot->id]), 'Плохой запрос');

        $this->assertSame(config('bots.agent.refusal_message'), $result->text);
    }

    public function test_an_answer_cut_before_any_text_is_reported_as_empty(): void
    {
        $this->fakeProviders([$this->claudeText('', 'max_tokens')]);
        $bot = Bot::factory()->withPublishedPrompt()->create();

        $this->expectException(AgentEmptyAnswer::class);

        $this->runAgent($bot, Conversation::factory()->create(['bot_id' => $bot->id]), 'Привет');
    }

    public function test_a_bot_without_a_published_prompt_cannot_answer(): void
    {
        $this->fakeProviders();
        $bot = Bot::factory()->create();

        $this->expectException(NoPublishedPrompt::class);

        $this->runAgent($bot, Conversation::factory()->create(['bot_id' => $bot->id]), 'Привет');
    }

    private function runAgent(Bot $bot, Conversation $conversation, string $text, ?AgentBudget $budget = null): AgentResult
    {
        return app(AgentRunner::class)->run(
            $bot,
            $conversation,
            new ConversationHistory([LlmMessage::user($text)], null),
            $budget ?? AgentBudget::start(),
        );
    }

    private function registerOrderStatusTool(): void
    {
        app(ToolRegistry::class)->register(new class implements BotTool
        {
            public function name(): string
            {
                return 'order_status';
            }

            public function description(): string
            {
                return 'Look up the delivery status of an order by its number.';
            }

            public function schema(): array
            {
                return ['type' => 'object', 'properties' => ['order' => ['type' => 'string']], 'required' => ['order']];
            }

            public function hasSideEffects(): bool
            {
                return false;
            }

            public function handle(array $input, ToolContext $context): ToolResult
            {
                if ($input['order'] === 'BOOM') {
                    throw new RuntimeException('database is down');
                }

                return ToolResult::ok("Order {$input['order']}: in transit");
            }
        });
    }
}
