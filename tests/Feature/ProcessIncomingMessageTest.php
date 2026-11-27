<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Agent\AgentRunner;
use App\Agent\ConversationMemory;
use App\Channels\ChannelManager;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Jobs\ProcessIncomingMessage;
use App\Models\Bot;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Sleep;
use Tests\Support\FakesBotProviders;
use Tests\TestCase;

class ProcessIncomingMessageTest extends TestCase
{
    use FakesBotProviders;
    use RefreshDatabase;

    private Bot $bot;

    private Conversation $conversation;

    protected function setUp(): void
    {
        parent::setUp();

        Sleep::fake();
        $this->bot = Bot::factory()->withPublishedPrompt()->create();
        $this->conversation = Conversation::factory()->create(['bot_id' => $this->bot->id, 'external_chat_id' => '777']);
    }

    public function test_it_remembers_the_dialogue_on_the_next_turn(): void
    {
        $this->fakeProviders([$this->claudeText('Здравствуйте, Азиз!'), $this->claudeText('Вас зовут Азиз.')]);

        ProcessIncomingMessage::dispatchSync($this->incoming('Меня зовут Азиз')->id);
        ProcessIncomingMessage::dispatchSync($this->incoming('Как меня зовут?')->id);

        $this->assertSame(['Здравствуйте, Азиз!', 'Вас зовут Азиз.'], $this->telegramTexts());
        $this->assertSame([
            ['role' => 'user', 'content' => 'Меня зовут Азиз'],
            ['role' => 'assistant', 'content' => 'Здравствуйте, Азиз!'],
            ['role' => 'user', 'content' => 'Как меня зовут?'],
        ], $this->claudeRequests()[1]['messages']);
    }

    public function test_it_stores_usage_model_and_latency_on_the_reply(): void
    {
        $this->fakeProviders([$this->claudeText('Готово')]);

        ProcessIncomingMessage::dispatchSync($this->incoming('Привет')->id);

        $reply = Message::where('role', MessageRole::Assistant)->sole();
        $this->assertSame(MessageStatus::Sent, $reply->status);
        $this->assertSame('claude-opus-5-5', $reply->model);
        $this->assertSame(120, $reply->tokens_in);
        $this->assertSame(30, $reply->tokens_out);
        $this->assertSame(80, $reply->cache_read_tokens);
        $this->assertSame('9001', $reply->external_message_id);
        $this->assertNotNull($reply->latency_ms);
    }

    public function test_only_the_last_messages_of_the_history_window_are_sent(): void
    {
        $this->fakeProviders([$this->claudeText('Ок')]);
        $this->bot->update(['max_history' => 3]);

        Message::factory()->answered()->text('самое старое')->create(['conversation_id' => $this->conversation->id]);
        Message::factory()->fromAssistant()->text('старый ответ')->create(['conversation_id' => $this->conversation->id]);
        Message::factory()->answered()->text('вопрос один')->create(['conversation_id' => $this->conversation->id]);
        Message::factory()->fromAssistant()->text('ответ один')->create(['conversation_id' => $this->conversation->id]);

        ProcessIncomingMessage::dispatchSync($this->incoming('вопрос два')->id);

        $this->assertSame([
            ['role' => 'user', 'content' => 'вопрос один'],
            ['role' => 'assistant', 'content' => 'ответ один'],
            ['role' => 'user', 'content' => 'вопрос два'],
        ], $this->claudeRequests()[0]['messages']);
    }

    public function test_several_waiting_messages_get_one_reply(): void
    {
        $this->fakeProviders([$this->claudeText('Отвечаю на оба вопроса.')]);
        $first = $this->incoming('Сколько стоит?');
        $second = $this->incoming('И когда привезёте?');

        ProcessIncomingMessage::dispatchSync($first->id);
        ProcessIncomingMessage::dispatchSync($second->id);

        $this->assertCount(1, $this->claudeRequests());
        $this->assertCount(1, $this->telegramTexts());
        $this->assertSame(2, Message::where('status', MessageStatus::Answered)->count());
    }

    public function test_an_already_answered_message_is_not_answered_again(): void
    {
        $this->fakeProviders([$this->claudeText('Ответ')]);
        $message = $this->incoming('Привет');

        ProcessIncomingMessage::dispatchSync($message->id);
        ProcessIncomingMessage::dispatchSync($message->id);

        $this->assertCount(1, $this->telegramTexts());
    }

    public function test_it_does_nothing_while_another_run_holds_the_conversation(): void
    {
        $this->fakeProviders([$this->claudeText('Ответ')]);
        $message = $this->incoming('Привет');
        $lock = Cache::lock('conv:'.$this->conversation->id, 60);
        $lock->get();

        ProcessIncomingMessage::dispatchSync($message->id);

        $this->assertSame(MessageStatus::Pending, $message->fresh()->status);
        Http::assertNothingSent();

        $lock->release();
    }

    public function test_when_claude_is_overloaded_it_retries_once_then_says_later_and_queues_the_message(): void
    {
        Queue::fake();
        $this->fakeProviders([
            Http::response($this->claudeError('overloaded_error'), 529),
            Http::response($this->claudeError('overloaded_error'), 529),
        ]);
        $message = $this->incoming('Привет');

        (new ProcessIncomingMessage($message->id))->handle(...$this->jobDependencies());

        $this->assertCount(2, $this->claudeRequests());
        Sleep::assertSleptTimes(1);
        $this->assertSame([config('bots.agent.busy_message')], $this->telegramTexts());

        $message->refresh();
        $this->assertSame(MessageStatus::Pending, $message->status);
        $this->assertSame(1, $message->attempts);
        $this->assertNotNull($message->busy_notified_at);
        Queue::assertPushed(ProcessIncomingMessage::class, fn (ProcessIncomingMessage $job): bool => $job->messageId === $message->id);
    }

    public function test_the_queued_retry_answers_without_a_second_later_notice(): void
    {
        Queue::fake();
        $this->fakeProviders([
            Http::response($this->claudeError('rate_limit_error'), 429),
            Http::response($this->claudeError('rate_limit_error'), 429),
            $this->claudeText('Теперь отвечаю.'),
        ]);
        $message = $this->incoming('Привет');

        (new ProcessIncomingMessage($message->id))->handle(...$this->jobDependencies());
        (new ProcessIncomingMessage($message->id))->handle(...$this->jobDependencies());

        $this->assertSame([config('bots.agent.busy_message'), 'Теперь отвечаю.'], $this->telegramTexts());
        $this->assertSame(MessageStatus::Answered, $message->fresh()->status);
    }

    public function test_it_gives_up_after_the_allowed_attempts(): void
    {
        Queue::fake();
        $this->fakeProviders(array_fill(0, 4, Http::response($this->claudeError('overloaded_error'), 529)));
        $message = $this->incoming('Привет');

        (new ProcessIncomingMessage($message->id))->handle(...$this->jobDependencies());
        (new ProcessIncomingMessage($message->id))->handle(...$this->jobDependencies());

        $this->assertSame(MessageStatus::Failed, $message->fresh()->status);
        $this->assertCount(1, $this->telegramTexts());
        Queue::assertPushed(ProcessIncomingMessage::class, 1);
    }

    public function test_a_rejected_request_fails_the_message_without_retry(): void
    {
        Queue::fake();
        $this->fakeProviders([Http::response($this->claudeError('invalid_request_error', 'bad model'), 400)]);
        $message = $this->incoming('Привет');

        (new ProcessIncomingMessage($message->id))->handle(...$this->jobDependencies());

        $message->refresh();
        $this->assertSame(MessageStatus::Failed, $message->status);
        $this->assertStringContainsString('bad model', $message->error);
        $this->assertSame([], $this->telegramTexts());
        Queue::assertNothingPushed();
    }

    public function test_group_replies_quote_the_question_and_name_the_authors(): void
    {
        $this->fakeProviders([$this->claudeText('Доставка бесплатная.')]);
        $group = Conversation::factory()->group()->create(['bot_id' => $this->bot->id, 'external_chat_id' => '-100500']);
        $message = $this->incoming('@test_bot сколько доставка?', $group, externalId: '4242');
        $message->contact()->associate(Contact::factory()->create([
            'bot_id' => $this->bot->id, 'first_name' => 'Dilnoza', 'last_name' => null,
        ]))->save();

        ProcessIncomingMessage::dispatchSync($message->id);

        $this->assertSame('[Dilnoza]: @test_bot сколько доставка?', $this->claudeRequests()[0]['messages'][0]['content']);
        Http::assertSent(fn ($request): bool => str_contains($request->url(), '/sendMessage')
            && $request['reply_parameters']['message_id'] === 4242);
    }

    public function test_old_messages_are_folded_into_a_summary(): void
    {
        config(['bots.memory.summarize_batch' => 2]);
        $this->bot->update(['max_history' => 2]);
        $this->fakeProviders([$this->claudeText('Ок'), $this->claudeText('Клиент Азиз спрашивал про чай.')]);

        Message::factory()->answered()->text('Я Азиз, нужен чай')->create(['conversation_id' => $this->conversation->id]);
        Message::factory()->fromAssistant()->text('Какой чай?')->create(['conversation_id' => $this->conversation->id]);
        Message::factory()->answered()->text('Зелёный')->create(['conversation_id' => $this->conversation->id]);

        ProcessIncomingMessage::dispatchSync($this->incoming('Сколько стоит?')->id);

        $this->conversation->refresh();
        $this->assertSame('Клиент Азиз спрашивал про чай.', $this->conversation->summary);
        $this->assertNotNull($this->conversation->summarized_until_message_id);
        $this->assertSame(config('bots.llm.claude.eval_model'), $this->claudeRequests()[1]['model']);
    }

    private function incoming(string $text, ?Conversation $conversation = null, ?string $externalId = null): Message
    {
        return Message::factory()->text($text)->create([
            'conversation_id' => ($conversation ?? $this->conversation)->id,
            'external_message_id' => $externalId,
        ]);
    }

    /**
     * @return list<object>
     */
    private function jobDependencies(): array
    {
        return [
            app(ChannelManager::class),
            app(AgentRunner::class),
            app(ConversationMemory::class),
        ];
    }
}
