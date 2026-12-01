<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Crm\TicketSorter;
use App\Enums\ChatPurpose;
use App\Enums\ContactKind;
use App\Enums\TicketKind;
use App\Livewire\Panel\Chats\Index as ChatIndex;
use App\Livewire\Panel\Settings\Categories;
use App\Livewire\Panel\Settings\CategoryForm;
use App\Models\Bot;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\ConversationCase;
use App\Models\Message;
use App\Models\TicketCategory;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Support\FakesBotProviders;
use Tests\TestCase;

/**
 * Part A of the bot in client groups (owner, 2026-12-01): five minutes after the client
 * writes, the bot either asks one short clarifying question or makes the ticket and tells
 * the chat. Switched on and off per group.
 */
class BotInClientGroupsTest extends TestCase
{
    use FakesBotProviders;
    use RefreshDatabase;

    private const GROUP = ['chat' => ['id' => -500, 'type' => 'group', 'title' => 'Korzinka support']];

    private const STAFF = ['from' => ['id' => 42]];

    private Bot $bot;

    private Conversation $chat;

    private Company $client;

    protected function setUp(): void
    {
        parent::setUp();

        config(['bots.cases.auto_sort' => true, 'bots.cases.sort_quiet_seconds' => 300, 'bots.cases.clarify' => true]);

        $this->bot = Bot::factory()->withPublishedPrompt()->create(['username' => 'test_bot']);
        Contact::factory()->takingTickets()->create(['bot_id' => $this->bot->id, 'external_id' => '42', 'kind' => ContactKind::Staff]);
        $this->client = Company::create(['workspace_id' => $this->bot->workspace_id, 'name' => 'Korzinka', 'auto_tickets' => true]);
        $this->chat = Conversation::factory()->group()->create([
            'bot_id' => $this->bot->id, 'external_chat_id' => '-500', 'title' => 'Korzinka support', 'purpose' => ChatPurpose::Client,
            'company_id' => $this->client->id,
        ]);
    }

    public function test_the_bot_asks_what_is_not_clear_and_makes_the_ticket_after_the_answer(): void
    {
        $this->fakeProviders([
            $this->claudeToolUse('sort_messages', ['tickets' => [], 'question' => [
                'messages' => [1], 'text' => 'Assalomu alaykum! Men RSG bot yordamchisiman. Qaysi skaner va nechta kerak?',
            ]]),
            $this->claudeToolUse('sort_messages', ['tickets' => [
                ['kind' => 'order', 'title' => 'Ikki dona Honeywell skaner', 'description' => 'Mijozga ikki dona Honeywell 1450g skaner kerak.', 'messages' => [1, 2, 3]],
            ]]),
        ]);

        $this->postUpdate($this->bot, $this->telegramUpdate('Skaner kerak edi', 1, self::GROUP));
        $vague = Message::sole();

        $this->travel(2)->minutes();
        $this->assertSame(0, app(TicketSorter::class)->sortWaiting(), 'Five minutes have not passed yet.');

        $this->travel(4)->minutes();
        $this->assertSame(1, app(TicketSorter::class)->sortWaiting());

        $this->assertStringContainsString("<may_ask>yes</may_ask>\n<introduced>no</introduced>", $this->claudeRequests()[0]['messages'][0]['content']);
        $this->assertSame(['Assalomu alaykum! Men RSG bot yordamchisiman. Qaysi skaner va nechta kerak?'], $this->telegramTexts());
        $this->assertSame($vague->external_message_id, (string) $this->sentToTelegram()[0]['reply_parameters']['message_id'], 'The question is a reply to the client.');
        $this->assertSame(0, ConversationCase::count(), 'Nothing is a ticket while the bot waits for the answer.');
        $this->assertSame(1, $this->chat->fresh()->clarifications_asked);

        $question = Message::where('role', 'assistant')->sole();
        $this->assertNull($question->case_id);

        $this->postUpdate($this->bot, $this->telegramUpdate('Honeywell 1450g, 2 ta', 2, self::GROUP));
        $this->travel(6)->minutes();
        $this->assertSame(1, app(TicketSorter::class)->sortWaiting());

        $second = $this->claudeRequests()[1]['messages'][0]['content'];
        $this->assertStringContainsString('<introduced>yes</introduced>', $second, 'The bot does not introduce itself twice.');
        $this->assertStringContainsString('<message n="2" from="assistant">', $second, 'The model sees its own question next to the answer.');

        $ticket = ConversationCase::sole();
        $this->assertSame(TicketKind::Order, $ticket->kind);
        $this->assertSame(4, $ticket->messages()->count(), 'The request, the question, the answer and the notice are one ticket.');
        $this->assertSame(0, $this->chat->fresh()->clarifications_asked);

        $told = $this->telegramTexts()[1];
        $this->assertStringContainsString('«Ikki dona Honeywell skaner»', $told);
        $this->assertStringContainsString('Скоро менеджер возьмёт его в работу и ответит вам.', $told, 'In the Telegram language of the client.');
    }

    public function test_no_question_when_our_employee_already_wrote(): void
    {
        $this->fakeProviders([$this->claudeToolUse('sort_messages', ['tickets' => [
            ['kind' => 'problem', 'title' => 'Kassa ishlamayapti', 'description' => 'Kassa ishlamayapti.', 'messages' => [1, 2]],
        ], 'question' => ['messages' => [1], 'text' => 'Qaysi kassa?']])]);

        $this->postUpdate($this->bot, $this->telegramUpdate('Kassa ishlamayapti', 1, self::GROUP));
        $this->postUpdate($this->bot, $this->telegramUpdate('Hozir qarayman', 2, self::GROUP + self::STAFF));
        $this->travel(6)->minutes();

        $this->assertSame(1, app(TicketSorter::class)->sortWaiting());

        $this->assertStringContainsString('<may_ask>no</may_ask>', $this->claudeRequests()[0]['messages'][0]['content']);
        $told = $this->telegramTexts();
        $this->assertCount(1, $told, 'Only the ticket is told; the question is dropped.');
        $this->assertStringNotContainsString('Скоро менеджер', $told[0], 'Our employee is already on it.');
        $this->assertSame(TicketKind::Problem, ConversationCase::sole()->kind);
    }

    public function test_an_unanswered_question_is_not_asked_again(): void
    {
        $this->fakeProviders([
            $this->claudeToolUse('sort_messages', ['tickets' => [], 'question' => ['messages' => [1], 'text' => 'Nima ishlamayapti?']]),
            $this->claudeToolUse('sort_messages', ['tickets' => [], 'question' => ['messages' => [1], 'text' => 'Yana so‘rayman?']]),
        ]);

        $this->postUpdate($this->bot, $this->telegramUpdate('Ishlamayapti', 1, self::GROUP));
        $this->travel(6)->minutes();
        app(TicketSorter::class)->sortWaiting();

        $this->travel(6)->minutes();
        app(TicketSorter::class)->sortWaiting();

        $this->assertStringContainsString('<may_ask>no</may_ask>', $this->claudeRequests()[1]['messages'][0]['content']);
        $this->assertCount(1, $this->telegramTexts(), 'The bot never asks twice in a row without an answer.');
        $this->assertSame(Message::max('id'), $this->chat->fresh()->sorted_until_message_id, 'With no question the batch is decided.');
    }

    public function test_sorting_waits_while_a_voice_message_is_turned_into_text(): void
    {
        config(['bots.voice.neuronai.api_key' => 'nai_test', 'bots.voice.listen' => true]);
        $this->fakeProviders([$this->claudeToolUse('sort_messages', ['tickets' => [
            ['kind' => 'problem', 'title' => 'Tarozi yonmayapti', 'description' => 'Tarozi yonmayapti.', 'messages' => [1]],
        ]])]);

        $update = $this->telegramUpdate('', 1, self::GROUP + ['voice' => ['file_id' => 'VOICE-1', 'file_unique_id' => 'uv1', 'duration' => 4, 'mime_type' => 'audio/ogg', 'file_size' => 12_000]]);
        unset($update['message']['text']);
        $this->postUpdate($this->bot, $update);

        $this->travel(6)->minutes();
        $this->assertSame(0, app(TicketSorter::class)->sortWaiting(), 'The words of the recording are not known yet.');
        $this->assertSame([], $this->claudeRequests());

        $voice = Message::sole();
        $content = $voice->content;
        $content[0]['transcript'] = 'Tarozi yonmayapti';
        $voice->update(['content' => $content]);

        $this->assertSame(1, app(TicketSorter::class)->sortWaiting());
        $this->assertStringContainsString('Tarozi yonmayapti', $this->claudeRequests()[0]['messages'][0]['content']);
    }

    public function test_the_bot_is_switched_on_and_off_per_group_and_starts_from_the_next_message(): void
    {
        $this->fakeProviders([$this->claudeToolUse('sort_messages', ['tickets' => [
            ['kind' => 'problem', 'title' => 'Printer chek chiqarmayapti', 'description' => 'Printer chek chiqarmayapti.', 'messages' => [1]],
        ]])]);
        $this->client->update(['auto_tickets' => false]);

        $this->postUpdate($this->bot, $this->telegramUpdate('Eski xabar', 1, self::GROUP));
        $this->travel(6)->minutes();
        $this->assertSame(0, app(TicketSorter::class)->sortWaiting(), 'Off for the client, nothing set for the group.');

        $admin = User::factory()->create();
        $admin->workspaces()->attach($this->bot->workspace_id, ['role' => 'admin']);
        $this->actingAs($admin);

        Livewire::test(ChatIndex::class)->assertSee('Bot: as set for the client')->call('setTickets', $this->chat->id, '1');
        $this->assertTrue($this->chat->fresh()->auto_tickets);
        $this->assertSame(Message::max('id'), $this->chat->fresh()->sorted_until_message_id, 'The history of the chat never becomes tickets.');

        $this->postUpdate($this->bot, $this->telegramUpdate('Printer chek chiqarmayapti', 2, self::GROUP));
        $this->travel(6)->minutes();
        $this->assertSame(1, app(TicketSorter::class)->sortWaiting());
        $this->assertSame('Printer chek chiqarmayapti', ConversationCase::sole()->topic);
        $this->assertStringNotContainsString('Eski xabar', $this->claudeRequests()[0]['messages'][0]['content']);

        // Off for the group wins over on for the client.
        $this->client->update(['auto_tickets' => true]);
        Livewire::test(ChatIndex::class)->call('setTickets', $this->chat->id, '0');
        $this->postUpdate($this->bot, $this->telegramUpdate('Yana bir narsa', 3, self::GROUP));
        $this->travel(6)->minutes();
        $this->assertSame(0, app(TicketSorter::class)->sortWaiting());
        $this->assertCount(1, $this->claudeRequests());
    }

    public function test_the_ai_gets_the_categories_and_the_local_time_and_the_ticket_gets_its_category(): void
    {
        $scanners = TicketCategory::create([
            'workspace_id' => $this->bot->workspace_id, 'name' => 'Barcode scanners', 'kind' => 'order',
            'recognise' => 'The client wants to buy a barcode scanner.', 'clarify' => "- brand: Newland, Mindeo or RSG\n- quantity",
        ]);
        TicketCategory::create(['workspace_id' => $this->bot->workspace_id, 'name' => 'Old', 'is_active' => false, 'clarify' => 'switched off']);
        $this->fakeProviders([
            $this->claudeToolUse('sort_messages', ['tickets' => [
                ['title' => 'Newland skaner, 3 ta', 'description' => 'Uchta Newland skaner.', 'messages' => [1], 'category' => $scanners->id],
            ]]),
            $this->claudeToolUse('sort_messages', ['tickets' => [
                ['kind' => 'problem', 'title' => 'Boshqa', 'description' => 'Boshqa.', 'messages' => [1], 'category' => 99999],
            ]]),
        ]);

        $this->travelTo(now()->setTimezone((string) config('bots.timezone'))->setTime(8, 50));
        $this->postUpdate($this->bot, $this->telegramUpdate('3 ta Newland skaner kerak', 1, self::GROUP));
        $this->travel(6)->minutes();
        $this->assertSame(1, app(TicketSorter::class)->sortWaiting());

        $material = $this->claudeRequests()[0]['messages'][0]['content'];
        $this->assertStringContainsString('<category id="'.$scanners->id.'" kind="order" name="Barcode scanners">', $material);
        $this->assertStringContainsString('Newland, Mindeo or RSG', $material);
        $this->assertStringNotContainsString('switched off', $material, 'A switched-off category is not shown to the AI.');
        $this->assertMatchesRegularExpression('/<local_time>\d{4}-\d{2}-\d{2} 08:56, \w+day<\/local_time>/', $material, 'Local time, for the greeting of the time of day.');

        $ticket = ConversationCase::sole();
        $this->assertSame($scanners->id, $ticket->category_id);
        $this->assertSame(TicketKind::Order, $ticket->kind, 'The kind comes from the category when the model leaves it out.');

        $this->postUpdate($this->bot, $this->telegramUpdate('Yana bir narsa', 2, self::GROUP));
        $this->travel(6)->minutes();
        app(TicketSorter::class)->sortWaiting();
        $this->assertNull(ConversationCase::where('topic', 'Boshqa')->sole()->category_id, 'An unknown category id is dropped.');
    }

    public function test_an_admin_keeps_the_list_of_categories_and_an_operator_cannot(): void
    {
        $operator = User::factory()->create();
        $operator->workspaces()->attach($this->bot->workspace_id, ['role' => 'operator']);
        $this->actingAs($operator);
        $this->get(route('panel.settings.categories'))->assertForbidden();

        $admin = User::factory()->create();
        $admin->workspaces()->attach($this->bot->workspace_id, ['role' => 'admin']);
        $this->actingAs($admin);

        Livewire::test(CategoryForm::class)
            ->set('name', 'Printers')
            ->set('kind', 'order')
            ->set('recognise', 'The client wants a printer.')
            ->set('clarify', "- width\n- quantity")
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('panel.settings.categories'));

        $category = TicketCategory::sole();
        $this->assertSame(TicketKind::Order, $category->kind);

        Livewire::test(CategoryForm::class)->set('name', 'Printers')->call('save')->assertHasErrors('name');

        Livewire::test(Categories::class)->assertSee('Printers')->call('toggle', $category->id);
        $this->assertFalse($category->fresh()->is_active);

        $this->get(route('panel.settings.categories.edit', ['category' => $category->id]))->assertOk()->assertSee('What the bot asks the client');
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function sentToTelegram(): array
    {
        return Http::recorded(fn (Request $request): bool => str_contains($request->url(), '/sendMessage'))
            ->map(fn (array $pair): array => $pair[0]->data())
            ->values()
            ->all();
    }
}
