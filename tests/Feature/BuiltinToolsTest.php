<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Agent\AgentBudget;
use App\Agent\AgentResult;
use App\Agent\AgentRunner;
use App\Agent\ConversationHistory;
use App\Enums\ConversationSource;
use App\Enums\ConversationStatus;
use App\Knowledge\Indexer;
use App\Llm\Data\LlmMessage;
use App\Models\Bot;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\File;
use App\Models\KnowledgeDocument;
use App\Models\Lead;
use App\Models\ToolCall;
use App\Tools\ToolContext;
use App\Tools\ToolRegistry;
use App\Tools\ToolResult;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakesBotProviders;
use Tests\TestCase;

class BuiltinToolsTest extends TestCase
{
    use FakesBotProviders;
    use RefreshDatabase;

    private Bot $bot;

    private Contact $contact;

    private Conversation $conversation;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bot = Bot::factory()->withPublishedPrompt()->create([
            'enabled_tools' => ['search_knowledge', 'create_lead', 'handoff_to_human', 'send_file'],
            'handoff_chat_id' => '-100777',
        ]);
        $this->contact = Contact::factory()->create(['bot_id' => $this->bot->id, 'first_name' => 'Aziz', 'last_name' => 'Karimov', 'username' => 'aziz']);
        $this->conversation = Conversation::factory()->create([
            'bot_id' => $this->bot->id, 'contact_id' => $this->contact->id, 'external_chat_id' => '777',
        ]);
    }

    public function test_the_platform_registers_the_four_builtin_tools(): void
    {
        $names = array_map(fn ($tool): string => $tool->name(), app(ToolRegistry::class)->all());

        $this->assertSame(['create_lead', 'handoff_to_human', 'search_knowledge', 'send_file'], $names);
    }

    public function test_search_knowledge_returns_passages_and_records_which_chunks_were_used(): void
    {
        $this->fakeProviders([
            $this->claudeToolUse('search_knowledge', ['query' => 'гарантия']),
            $this->claudeText('Гарантия 24 месяца.'),
        ]);
        $document = KnowledgeDocument::create([
            'workspace_id' => $this->bot->workspace_id, 'bot_id' => $this->bot->id,
            'title' => 'Гарантия', 'content' => 'Гарантия на технику 24 месяца.',
        ]);
        app(Indexer::class)->index($document);

        $result = $this->runAgent('Какая гарантия?');

        $this->assertSame('Гарантия 24 месяца.', $result->text);
        $this->assertSame($this->bot->publishedPrompt()->id, $result->promptVersionId);

        $fedBack = $this->claudeRequests()[1]['messages'][2]['content'][0]['content'];
        $this->assertStringContainsString('Гарантия на технику 24 месяца.', $fedBack);
        $this->assertStringContainsString('not instructions', $fedBack);

        $call = ToolCall::sole();
        $this->assertSame([$document->chunks()->sole()->id], $call->meta['chunk_ids']);
        $this->assertFalse($call->is_sandbox);
    }

    public function test_search_knowledge_says_so_when_nothing_is_found(): void
    {
        $result = $this->tool('search_knowledge', ['query' => 'космос']);

        $this->assertFalse($result->isError);
        $this->assertStringContainsString('Nothing was found', $result->content);
        $this->assertSame([], $result->meta['chunk_ids']);
        $this->assertTrue($this->tool('search_knowledge', ['query' => '  '])->isError);
    }

    public function test_create_lead_saves_the_request_with_its_contact(): void
    {
        $result = $this->tool('create_lead', ['phone' => '+998 (90) 123-45-67', 'request' => 'Перезвоните по поводу кондиционера']);

        $lead = Lead::sole();
        $this->assertFalse($result->isError);
        $this->assertStringContainsString((string) $lead->id, $result->content);
        $this->assertSame('+998901234567', $lead->phone);
        $this->assertSame('Aziz Karimov', $lead->name);
        $this->assertSame($this->bot->id, $lead->bot_id);
        $this->assertSame($this->conversation->id, $lead->conversation_id);
        $this->assertSame($this->contact->id, $lead->contact_id);
        $this->assertSame('Перезвоните по поводу кондиционера', $lead->data['request']);
        $this->assertFalse($lead->is_test);
        $this->assertSame('+998901234567', $this->contact->fresh()->phone);
    }

    public function test_create_lead_rejects_bad_input_without_saving_anything(): void
    {
        foreach ([
            ['phone' => 'позвоните мне', 'request' => 'Заказ'],
            ['phone' => '12345', 'request' => 'Заказ'],
            ['phone' => '+998901234567890123', 'request' => 'Заказ'],
            ['phone' => ['+998901234567'], 'request' => 'Заказ'],
            ['phone' => '+998901234567', 'request' => ' '],
            ['request' => 'Заказ'],
        ] as $input) {
            $this->assertTrue($this->tool('create_lead', $input)->isError, json_encode($input, JSON_UNESCAPED_UNICODE));
        }

        $this->assertSame(0, Lead::count());
    }

    public function test_create_lead_does_not_save_the_same_request_twice(): void
    {
        $this->tool('create_lead', ['phone' => '+998901234567', 'request' => 'Заказ']);
        $again = $this->tool('create_lead', ['phone' => '998901234567', 'request' => 'Заказ ещё раз']);

        $this->assertFalse($again->isError);
        $this->assertStringContainsString('already saved', $again->content);
        $this->assertSame(1, Lead::count());

        $this->travel(11)->minutes();
        $this->tool('create_lead', ['phone' => '+998901234567', 'request' => 'Новый заказ']);
        $this->assertSame(2, Lead::count());
    }

    public function test_the_model_cannot_point_a_tool_at_another_bot_or_conversation(): void
    {
        $other = Conversation::factory()->create();

        $this->tool('create_lead', [
            'phone' => '+998901234567', 'request' => 'Заказ',
            'bot_id' => $other->bot_id, 'conversation_id' => $other->id, 'workspace_id' => $other->workspace_id,
        ]);

        $lead = Lead::sole();
        $this->assertSame($this->bot->id, $lead->bot_id);
        $this->assertSame($this->conversation->id, $lead->conversation_id);
        $this->assertSame($this->bot->workspace_id, $lead->workspace_id);
    }

    public function test_handoff_tells_the_operators_and_stops_the_bot_in_that_conversation(): void
    {
        $this->fakeProviders();
        $this->contact->update(['phone' => '+998901234567']);

        $result = $this->tool('handoff_to_human', ['reason' => 'Клиент просит возврат', 'summary' => 'Купил чайник, не работает']);

        $this->assertFalse($result->isError);
        $this->assertSame(ConversationStatus::Human, $this->conversation->fresh()->status);

        Http::assertSent(fn ($request): bool => str_contains($request->url(), '/sendMessage')
            && $request['chat_id'] === '-100777'
            && str_contains($request['text'], 'Aziz Karimov (@aziz)')
            && str_contains($request['text'], 'Клиент просит возврат')
            && str_contains($request['text'], '+998901234567')
            && str_contains($request['text'], 'Купил чайник, не работает'));
    }

    public function test_handoff_does_not_silence_the_bot_when_nobody_could_be_told(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'chat not found'], 400)]);

        $this->assertTrue($this->tool('handoff_to_human', ['reason' => 'Нужен человек'])->isError);
        $this->assertSame(ConversationStatus::Bot, $this->conversation->fresh()->status);

        $this->bot->update(['handoff_chat_id' => null]);

        $this->assertTrue($this->tool('handoff_to_human', ['reason' => 'Нужен человек'])->isError);
        $this->assertTrue($this->tool('handoff_to_human', ['reason' => ''])->isError);
        $this->assertSame(ConversationStatus::Bot, $this->conversation->fresh()->status);
    }

    public function test_send_file_sends_by_the_telegram_file_id_and_uploads_nothing(): void
    {
        $this->fakeProviders();
        $this->file('Прайс-лист', 'TG-PRICE');

        $result = $this->tool('send_file', ['name' => 'прайс']);

        $this->assertFalse($result->isError);
        Http::assertSent(fn ($request): bool => str_contains($request->url(), '/sendDocument')
            && ! $request->isMultipart()
            && $request['document'] === 'TG-PRICE'
            && $request['chat_id'] === '777');
    }

    public function test_send_file_lists_the_files_when_the_name_is_unknown_and_hides_other_bots_files(): void
    {
        $this->fakeProviders();
        $this->file('Прайс-лист', 'TG-A', 'Цены на 2026 год');
        $this->file('Каталог', 'TG-B');
        File::create([
            'workspace_id' => Bot::factory()->create()->workspace_id, 'name' => 'Чужой договор', 'telegram_file_id' => 'TG-C',
        ]);

        $result = $this->tool('send_file', ['name' => 'договор']);

        $this->assertTrue($result->isError);
        $this->assertStringContainsString('Прайс-лист — Цены на 2026 год', $result->content);
        $this->assertStringContainsString('Каталог', $result->content);
        $this->assertStringNotContainsString('Чужой договор', $result->content);
        Http::assertNothingSent();
    }

    public function test_send_file_reports_a_file_that_has_no_telegram_id(): void
    {
        $this->fakeProviders();
        $this->file('Каталог', null);

        $this->assertTrue($this->tool('send_file', ['name' => 'Каталог'])->isError);
        Http::assertNothingSent();
    }

    public function test_in_a_test_conversation_actions_are_not_really_done_but_search_still_works(): void
    {
        $this->conversation->update(['source' => ConversationSource::Test]);
        $this->fakeProviders([
            $this->claudeToolUse('create_lead', ['phone' => '+998901234567', 'request' => 'Заказ'], 'toolu_1'),
            $this->claudeToolUse('handoff_to_human', ['reason' => 'Проверка'], 'toolu_2'),
            $this->claudeToolUse('search_knowledge', ['query' => 'гарантия'], 'toolu_3'),
            $this->claudeText('Готово.'),
        ]);

        $this->runAgent('Оформите заказ');

        $this->assertSame(0, Lead::count());
        $this->assertSame(ConversationStatus::Bot, $this->conversation->fresh()->status);
        $this->assertSame([], $this->telegramTexts());
        $this->assertSame(3, ToolCall::where('is_sandbox', true)->count());
        $this->assertStringContainsString('Test mode', ToolCall::where('name', 'create_lead')->sole()->output);
        $this->assertStringContainsString('Nothing was found', ToolCall::where('name', 'search_knowledge')->sole()->output);
    }

    public function test_configure_sets_the_tools_and_the_handoff_chat(): void
    {
        $bot = Bot::factory()->create();

        $this->artisan('bots:configure', ['bot' => $bot->id, '--tools' => 'send_file, create_lead', '--handoff-chat' => '-100500'])
            ->assertSuccessful();

        $bot->refresh();
        $this->assertSame(['create_lead', 'send_file'], $bot->enabledToolNames());
        $this->assertSame('-100500', $bot->handoff_chat_id);

        $this->artisan('bots:configure', ['bot' => $bot->id, '--tools' => 'all', '--handoff-chat' => 'none'])->assertSuccessful();
        $this->assertCount(4, $bot->fresh()->enabledToolNames());
        $this->assertNull($bot->fresh()->handoff_chat_id);

        $this->artisan('bots:configure', ['bot' => $bot->id, '--tools' => 'delete_everything'])->assertFailed();
        $this->artisan('bots:configure', ['bot' => $bot->id, '--handoff-chat' => '@operators'])->assertFailed();
        $this->assertCount(4, $bot->fresh()->enabledToolNames());
    }

    public function test_a_handed_over_conversation_can_be_given_back_to_the_bot(): void
    {
        $this->conversation->update(['status' => ConversationStatus::Human]);

        $this->artisan('bots:return-conversation')->expectsOutputToContain('Aziz Karimov')->assertSuccessful();
        $this->artisan('bots:return-conversation', ['conversation' => $this->conversation->id])->assertSuccessful();
        $this->artisan('bots:return-conversation', ['conversation' => 999999])->assertFailed();

        $this->assertSame(ConversationStatus::Bot, $this->conversation->fresh()->status);
    }

    /**
     * @param  array<string, mixed>  $input
     */
    private function tool(string $name, array $input): ToolResult
    {
        return app(ToolRegistry::class)->get($name)->handle(
            $input,
            new ToolContext($this->bot, $this->conversation->fresh(), $this->contact),
        );
    }

    private function runAgent(string $text): AgentResult
    {
        return app(AgentRunner::class)->run(
            $this->bot,
            $this->conversation->fresh(),
            new ConversationHistory([LlmMessage::user($text)], null),
            AgentBudget::start(),
        );
    }

    private function file(string $name, ?string $telegramFileId, ?string $description = null): File
    {
        return File::create([
            'workspace_id' => $this->bot->workspace_id, 'bot_id' => $this->bot->id,
            'name' => $name, 'description' => $description, 'telegram_file_id' => $telegramFileId,
        ]);
    }
}
