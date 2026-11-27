<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Agent\AgentBudget;
use App\Agent\AgentRunner;
use App\Agent\ConversationHistory;
use App\Agent\ConversationMemory;
use App\Channels\ChannelManager;
use App\Enums\BotVariant;
use App\Enums\ConversationSource;
use App\Enums\KnowledgeStatus;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Jobs\ProcessIncomingMessage;
use App\Knowledge\DraftIndex;
use App\Knowledge\KnowledgeHit;
use App\Knowledge\Retriever;
use App\Llm\Data\LlmMessage;
use App\Models\Bot;
use App\Models\Conversation;
use App\Models\KnowledgeChunk;
use App\Models\KnowledgeDocument;
use App\Models\Lead;
use App\Models\Message;
use App\Models\ToolCall;
use App\Releases\ReleaseManager;
use App\Sandbox\SandboxChat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use InvalidArgumentException;
use LogicException;
use Tests\Support\FakesBotProviders;
use Tests\TestCase;

class SandboxChatTest extends TestCase
{
    use FakesBotProviders;
    use RefreshDatabase;

    private Bot $bot;

    private ReleaseManager $releases;

    private SandboxChat $chat;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bot = Bot::factory()->withPublishedPrompt('Live instructions.')->create([
            'enabled_tools' => ['search_knowledge', 'create_lead'],
        ]);
        $this->releases = app(ReleaseManager::class);
        $this->chat = app(SandboxChat::class);
    }

    public function test_the_draft_answers_in_a_test_chat_and_nothing_reaches_telegram(): void
    {
        $this->releases->draft($this->bot)->update(['system_prompt' => 'Draft instructions.']);
        $this->fakeProviders([$this->claudeText('Hello from the draft.')]);

        $conversation = $this->chat->open($this->bot, ConversationSource::Test, 'user-1');
        $reply = $this->chat->ask($conversation, 'Hi', BotVariant::Draft);

        $this->assertFalse($reply->failed());
        $this->assertSame('Hello from the draft.', $reply->text);
        $this->assertStringContainsString('Draft instructions.', json_encode($this->claudeRequests()[0]['system']));
        $this->assertSame([], $this->telegramTexts());
        Http::assertNotSent(fn ($request): bool => str_contains($request->url(), 'api.telegram.org'));

        $answer = $conversation->messages()->where('role', MessageRole::Assistant)->sole();
        $this->assertSame($this->bot->draftPrompt()->id, $answer->prompt_version_id);
        $this->assertNull($answer->release_id, 'A draft answer belongs to no release.');
        $this->assertSame(MessageStatus::Answered, $conversation->messages()->where('role', MessageRole::User)->sole()->status);
        $this->assertSame('Live instructions.', $this->bot->fresh()->publishedPrompt()->system_prompt);
    }

    public function test_the_live_variant_answers_with_the_published_prompt(): void
    {
        $this->releases->draft($this->bot)->update(['system_prompt' => 'Draft instructions.']);
        $this->fakeProviders([$this->claudeText('Hello from live.')]);

        $conversation = $this->chat->open($this->bot, ConversationSource::Test, 'user-1');
        $this->chat->ask($conversation, 'Hi', BotVariant::Live);

        $system = json_encode($this->claudeRequests()[0]['system']);
        $this->assertStringContainsString('Live instructions.', $system);
        $this->assertStringNotContainsString('Draft instructions.', $system);
    }

    public function test_a_conversation_keeps_its_history_between_questions(): void
    {
        $this->fakeProviders([$this->claudeText('First answer.'), $this->claudeText('Second answer.')]);

        $conversation = $this->chat->open($this->bot, ConversationSource::Test, 'user-1');
        $this->chat->ask($conversation, 'One', BotVariant::Draft);
        $this->chat->ask($conversation, 'Two', BotVariant::Draft);

        $this->assertSame(['One', 'First answer.', 'Two'], array_column($this->claudeRequests()[1]['messages'], 'content'));
    }

    public function test_a_tool_with_a_side_effect_is_shown_but_not_really_run(): void
    {
        $this->fakeProviders([
            $this->claudeToolUse('create_lead', ['name' => 'Aziz', 'phone' => '+998901234567']),
            $this->claudeText('Your request is saved.'),
        ]);

        $conversation = $this->chat->open($this->bot, ConversationSource::Test, 'user-1');
        $reply = $this->chat->ask($conversation, 'Call me back', BotVariant::Draft);

        $this->assertSame(['create_lead'], $reply->toolNames());
        $this->assertTrue($reply->toolCalls[0]->is_sandbox);
        $this->assertSame(0, Lead::count());
    }

    public function test_a_failure_of_the_model_is_reported_and_recorded(): void
    {
        $this->fakeProviders([Http::response($this->claudeError('invalid_request_error', 'bad request'), 400)]);

        $conversation = $this->chat->open($this->bot, ConversationSource::Test, 'user-1');
        $reply = $this->chat->ask($conversation, 'Hi', BotVariant::Draft);

        $this->assertTrue($reply->failed());
        $this->assertStringContainsString('bad request', (string) $reply->error);
        $this->assertSame(MessageStatus::Failed, $conversation->messages()->sole()->status);
    }

    public function test_a_live_conversation_can_never_be_opened_or_answered_here(): void
    {
        $live = Conversation::factory()->create(['bot_id' => $this->bot->id]);

        try {
            $this->chat->open($this->bot, ConversationSource::Live, 'x');
            $this->fail('A live sandbox conversation was opened.');
        } catch (InvalidArgumentException) {
        }

        $this->expectException(InvalidArgumentException::class);
        $this->chat->ask($live, 'Hi', BotVariant::Draft);
    }

    public function test_the_draft_never_answers_a_real_conversation(): void
    {
        $live = Conversation::factory()->create(['bot_id' => $this->bot->id]);
        $this->fakeProviders([$this->claudeText('Should not be asked.')]);

        $this->expectException(LogicException::class);

        app(AgentRunner::class)->run(
            $this->bot,
            $live,
            new ConversationHistory([LlmMessage::user('Hi')], null),
            AgentBudget::start(),
            null,
            BotVariant::Draft,
        );
    }

    public function test_the_draft_searches_edited_knowledge_and_the_live_bot_does_not(): void
    {
        $delivery = $this->document('Delivery', 'Delivery takes three days.');
        $warranty = $this->document('Warranty', 'The warranty lasts twelve months.');
        $this->releases->publish($this->bot);

        $delivery->update(['content' => 'Delivery takes one day.']);
        $warranty->update(['archive_requested' => true]);
        $this->document('Payment', 'We accept cards and cash.');

        app(DraftIndex::class)->sync($this->bot);
        $retriever = app(Retriever::class);

        $this->assertSame(['Delivery takes three days.'], $this->contents($retriever->search($this->bot, 'delivery')));
        $this->assertSame(['Delivery takes one day.'], $this->contents($retriever->search($this->bot, 'delivery', variant: BotVariant::Draft)));

        $this->assertSame([], $retriever->search($this->bot, 'payment cards'), 'An unpublished document is invisible to customers.');
        $this->assertSame(['We accept cards and cash.'], $this->contents($retriever->search($this->bot, 'payment cards', variant: BotVariant::Draft)));

        $this->assertCount(1, $retriever->search($this->bot, 'warranty'));
        $this->assertSame([], $retriever->search($this->bot, 'warranty', variant: BotVariant::Draft), 'A document marked for removal is gone from the draft.');
    }

    public function test_draft_passages_follow_the_text_and_disappear_on_publish(): void
    {
        $delivery = $this->document('Delivery', 'Delivery takes three days.');
        $this->releases->publish($this->bot);
        $index = app(DraftIndex::class);

        $delivery->update(['content' => 'Delivery takes one day.']);
        $index->sync($this->bot);
        $delivery->update(['content' => 'Delivery takes two days.']);
        $index->sync($this->bot);

        $this->assertSame(
            ['Delivery takes two days.'],
            KnowledgeChunk::where('is_draft', true)->pluck('content')->all(),
        );

        // Back to the live text: no draft is left.
        $delivery->update(['content' => 'Delivery takes three days.']);
        $index->sync($this->bot);
        $this->assertSame(0, KnowledgeChunk::where('is_draft', true)->count());
        $this->assertNull($delivery->fresh()->draft_checksum);

        $delivery->update(['content' => 'Delivery takes one day.']);
        $index->sync($this->bot);
        $this->releases->publish($this->bot);

        $this->assertSame(0, KnowledgeChunk::where('is_draft', true)->count());
        $this->assertSame(['Delivery takes one day.'], $this->contents(app(Retriever::class)->search($this->bot, 'delivery')));
    }

    public function test_the_search_tool_of_a_draft_answer_reads_the_draft_knowledge(): void
    {
        $this->document('Delivery', 'Delivery takes one day.');
        $this->fakeProviders([
            $this->claudeToolUse('search_knowledge', ['query' => 'delivery']),
            $this->claudeText('One day.'),
        ]);

        $conversation = $this->chat->open($this->bot, ConversationSource::Test, 'user-1');
        $reply = $this->chat->ask($conversation, 'How long is delivery?', BotVariant::Draft);

        $this->assertStringContainsString('Delivery takes one day.', (string) ToolCall::sole()->output);
        $this->assertSame('One day.', $reply->text);
        $this->assertSame(KnowledgeStatus::Draft, KnowledgeDocument::sole()->status, 'Testing a draft does not publish it.');
    }

    public function test_sandbox_messages_are_never_picked_up_for_a_channel_answer(): void
    {
        Queue::fake();
        $conversation = $this->chat->open($this->bot, ConversationSource::Test, 'user-1');
        $message = Message::factory()->create([
            'bot_id' => $this->bot->id,
            'conversation_id' => $conversation->id,
            'status' => MessageStatus::Pending,
            'created_at' => now()->subMinutes(5),
        ]);

        $this->artisan('bots:recover-stuck')->assertSuccessful();
        Queue::assertNothingPushed();
        $this->assertSame(MessageStatus::Pending, $message->fresh()->status);

        $this->fakeProviders([$this->claudeText('Should not be sent.')]);
        (new ProcessIncomingMessage($message->id))->handle(...array_map(app(...), [
            ChannelManager::class, AgentRunner::class, ConversationMemory::class,
        ]));

        Http::assertNothingSent();
    }

    private function document(string $title, string $content): KnowledgeDocument
    {
        return KnowledgeDocument::create([
            'workspace_id' => $this->bot->workspace_id,
            'bot_id' => $this->bot->id,
            'title' => $title,
            'content' => $content,
        ]);
    }

    /**
     * @param  list<KnowledgeHit>  $hits
     * @return list<string>
     */
    private function contents(array $hits): array
    {
        return array_map(static fn ($hit): string => $hit->content, $hits);
    }
}
