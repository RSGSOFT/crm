<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Crm\TicketSorter;
use App\Enums\ChatPurpose;
use App\Enums\ContactKind;
use App\Livewire\Panel\Chats\Index as ChatIndex;
use App\Livewire\Panel\Clients\Form as ClientForm;
use App\Models\Bot;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\ConversationCase;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\FakesBotProviders;
use Tests\TestCase;

/**
 * The sorting agent: messages of a client chat wait without a ticket, and once
 * a minute the model decides which ticket each belongs to.
 */
class TicketSorterTest extends TestCase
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

        config(['bots.cases.auto_sort' => true, 'bots.cases.sort_quiet_seconds' => 30, 'bots.cases.sort_fallback_minutes' => 10]);

        $this->bot = Bot::factory()->withPublishedPrompt()->create(['username' => 'test_bot']);
        Contact::factory()->takingTickets()->create(['bot_id' => $this->bot->id, 'external_id' => '42', 'kind' => ContactKind::Staff]);
        $this->client = Company::create(['workspace_id' => $this->bot->workspace_id, 'name' => 'Korzinka', 'auto_tickets' => true]);
        $this->chat = Conversation::factory()->group()->create([
            'bot_id' => $this->bot->id, 'external_chat_id' => '-500', 'title' => 'Korzinka support', 'purpose' => ChatPurpose::Client,
            'company_id' => $this->client->id,
        ]);
    }

    public function test_messages_wait_and_the_agent_sorts_them_into_tickets_by_subject(): void
    {
        $this->fakeProviders([$this->claudeToolUse('sort_messages', ['tickets' => [
            ['title' => 'Tarozi yonmayapti', 'description' => 'Tarozi yonmayapti. Xodim ko‘rib chiqmoqda.', 'messages' => [1, 2]],
            ['title' => 'Ikkinchi kassaga skaner kerak', 'description' => 'Yana bitta skaner kerak.', 'messages' => [3]],
            ['title' => 'Our own talk', 'description' => 'No customer.', 'messages' => [2]],
        ]])]);

        $this->postUpdate($this->bot, $this->telegramUpdate('Весы не включаются', 1, self::GROUP));
        $this->postUpdate($this->bot, $this->telegramUpdate('Сейчас посмотрю', 2, self::GROUP + self::STAFF));
        $this->postUpdate($this->bot, $this->telegramUpdate('И ещё нужен сканер на вторую кассу', 3, self::GROUP));
        $this->postUpdate($this->bot, $this->telegramUpdate('Спасибо', 4, self::GROUP));
        [$scale, $answer, $scanner, $thanks] = Message::orderBy('id')->get()->all();

        $this->assertSame(0, ConversationCase::count(), 'Nothing is decided at the moment a message arrives.');
        $this->assertNull($scale->case_id);

        $this->assertSame(0, app(TicketSorter::class)->sortWaiting(), 'The chat is not quiet yet: a burst of messages is one call.');
        $this->assertSame([], $this->claudeRequests());

        $this->travel(1)->minutes();
        $this->assertSame(1, app(TicketSorter::class)->sortWaiting());

        $request = $this->claudeRequests()[0];
        $this->assertSame(config('bots.cases.draft_model'), $request['model']);
        $this->assertStringContainsString("<open_tickets>\nnone\n</open_tickets>", $request['messages'][0]['content']);
        $this->assertStringContainsString('<message n="2" from="our_employee">', $request['messages'][0]['content']);

        $first = ConversationCase::where('topic', 'Tarozi yonmayapti')->sole();
        $second = ConversationCase::where('topic', 'Ikkinchi kassaga skaner kerak')->sole();
        $this->assertSame(2, ConversationCase::count(), 'Our own words alone are never a ticket.');
        $this->assertSame($first->id, $scale->fresh()->case_id);
        $this->assertSame($first->id, $answer->fresh()->case_id);
        $this->assertSame($second->id, $scanner->fresh()->case_id);
        $this->assertNull($thanks->fresh()->case_id, 'Thanks are no ticket.');
        $this->assertSame($answer->contact_id, $first->assigned_contact_id);
        $this->assertTrue($first->first_staff_reply_at->equalTo($answer->created_at), 'The answer counts from the time it was written, not from the sorting.');
        $this->assertNull($second->first_reply_at);
        $this->assertSame($thanks->id, $this->chat->fresh()->sorted_until_message_id);

        $told = $this->telegramTexts();
        $this->assertCount(2, $told, 'The chat is told about each new ticket.');
        $this->assertStringContainsString('«Tarozi yonmayapti»', $told[0]);

        $this->assertSame(0, app(TicketSorter::class)->sortWaiting(), 'Decided messages are not sent again.');
        $this->assertCount(1, $this->claudeRequests());
    }

    public function test_a_later_message_continues_an_open_ticket_and_its_description_is_updated(): void
    {
        $foreign = ConversationCase::create([
            'workspace_id' => $this->bot->workspace_id, 'bot_id' => $this->bot->id,
            'conversation_id' => Conversation::factory()->group()->create(['bot_id' => $this->bot->id, 'purpose' => ChatPurpose::Client, 'company_id' => $this->client->id])->id,
            'status' => 'open', 'topic' => 'Other chat', 'started_at' => now(),
        ]);
        $ticket = ConversationCase::create([
            'workspace_id' => $this->bot->workspace_id, 'bot_id' => $this->bot->id, 'conversation_id' => $this->chat->id,
            'status' => 'open', 'topic' => 'Tarozi yonmayapti', 'summary' => 'Tarozi yonmayapti.', 'started_at' => now(), 'last_message_at' => now(),
        ]);
        $this->fakeProviders([$this->claudeToolUse('sort_messages', ['tickets' => [
            ['existing_ticket' => $ticket->id, 'description' => 'Tarozi yonmayapti. Qayta yoqilgandan keyin ham ishlamadi.', 'messages' => [1]],
            ['existing_ticket' => $foreign->id, 'description' => 'Not ours.', 'messages' => [2]],
        ]])]);

        $this->postUpdate($this->bot, $this->telegramUpdate('Перезагрузили, всё равно не работает', 1, self::GROUP));
        $this->postUpdate($this->bot, $this->telegramUpdate('Алло?', 2, self::GROUP));
        [$more, $hello] = Message::orderBy('id')->get()->all();

        $this->travel(1)->minutes();
        $this->assertSame(1, app(TicketSorter::class)->sortWaiting());

        $this->assertStringContainsString('<ticket id="'.$ticket->id.'">', $this->claudeRequests()[0]['messages'][0]['content']);
        $this->assertStringNotContainsString('Other chat', $this->claudeRequests()[0]['messages'][0]['content'], 'Only tickets of this chat are offered.');

        $this->assertSame($ticket->id, $more->fresh()->case_id);
        $this->assertSame('Tarozi yonmayapti. Qayta yoqilgandan keyin ham ishlamadi.', $ticket->fresh()->summary);
        $this->assertNull($hello->fresh()->case_id, 'A ticket of another chat is never used, and an entry with no title opens nothing.');
        $this->assertSame(2, ConversationCase::count());
        $this->assertSame([], $this->telegramTexts(), 'Nothing is announced when no ticket is created.');
    }

    public function test_our_own_message_joins_at_once_only_when_there_is_no_doubt(): void
    {
        $this->fakeProviders();

        // No open ticket and nothing waiting: our words are no ticket, and the model is not asked.
        $this->postUpdate($this->bot, $this->telegramUpdate('Коллеги, кто на смене?', 1, self::GROUP + self::STAFF));
        $this->travel(1)->minutes();
        $this->assertSame(0, app(TicketSorter::class)->sortWaiting());
        $this->assertSame([], $this->claudeRequests());
        $this->assertSame(Message::max('id'), $this->chat->fresh()->sorted_until_message_id);

        // Exactly one open ticket and nothing waiting: the answer joins it at once.
        $ticket = ConversationCase::create([
            'workspace_id' => $this->bot->workspace_id, 'bot_id' => $this->bot->id, 'conversation_id' => $this->chat->id,
            'status' => 'open', 'topic' => 'Tarozi yonmayapti', 'started_at' => now(), 'last_message_at' => now(),
        ]);
        $this->postUpdate($this->bot, $this->telegramUpdate('Мастер выехал', 2, self::GROUP + self::STAFF));
        $this->assertSame($ticket->id, Message::orderByDesc('id')->first()->case_id);
        $this->assertNotNull($ticket->fresh()->first_staff_reply_at);

        // A message of the client is waiting: the answer after it waits for the agent too.
        $this->postUpdate($this->bot, $this->telegramUpdate('А сканер когда привезёте?', 3, self::GROUP));
        $this->postUpdate($this->bot, $this->telegramUpdate('Завтра', 4, self::GROUP + self::STAFF));
        $this->assertNull(Message::orderByDesc('id')->first()->case_id);
    }

    public function test_when_the_model_keeps_failing_the_simple_rule_files_the_messages(): void
    {
        $this->fakeProviders([$this->claudeText('No tool.'), $this->claudeText('No tool again.')]);

        $this->postUpdate($this->bot, $this->telegramUpdate('Касса зависла', 1, self::GROUP));
        $this->postUpdate($this->bot, $this->telegramUpdate('Сейчас посмотрю', 2, self::GROUP + self::STAFF));

        $this->travel(1)->minutes();
        $this->assertSame(0, app(TicketSorter::class)->sortWaiting());
        $this->assertSame(0, ConversationCase::count(), 'For a while the agent simply tries again.');

        $this->travel(10)->minutes();
        $this->assertSame(1, app(TicketSorter::class)->sortWaiting());

        $ticket = ConversationCase::sole();
        $this->assertSame('Касса зависла', $ticket->topic);
        $this->assertSame(2, $ticket->messages()->count());
        $this->assertNotNull($ticket->first_staff_reply_at);
        $this->assertSame(Message::max('id'), $this->chat->fresh()->sorted_until_message_id);
    }

    public function test_only_sorted_client_chats_are_touched_and_the_agent_can_be_switched_off(): void
    {
        $this->fakeProviders([$this->claudeToolUse('sort_messages', ['tickets' => [['title' => 'Kassa', 'description' => 'Kassa qotdi.', 'messages' => [1]]]])]);

        // A new group nobody has sorted: its messages are only recorded.
        $new = ['chat' => ['id' => -700, 'type' => 'group', 'title' => 'Makro']];
        $this->postUpdate($this->bot, $this->telegramUpdate('Старое сообщение', 1, $new));
        $this->travel(1)->minutes();
        $this->assertSame(0, app(TicketSorter::class)->sortWaiting());
        $this->assertSame([], $this->claudeRequests());

        // The admin makes it a client chat: what was written before never turns into a ticket by itself.
        $group = Conversation::where('external_chat_id', '-700')->sole();
        $admin = User::factory()->create();
        $admin->workspaces()->attach($this->bot->workspace_id, ['role' => 'admin']);
        $this->actingAs($admin);
        Livewire::test(ChatIndex::class)->call('edit', $group->id)->set('editPurpose', 'client')->set('editCompany', (string) $this->client->id)->call('save')->assertHasNoErrors();
        $this->assertSame(0, app(TicketSorter::class)->sortWaiting());

        $this->postUpdate($this->bot, $this->telegramUpdate('Касса зависла', 2, $new));
        $this->travel(1)->minutes();

        config(['bots.cases.auto_sort' => false]);
        $this->assertSame(0, app(TicketSorter::class)->sortWaiting(), 'Switched off: nothing is sent to the model.');

        config(['bots.cases.auto_sort' => true]);
        $this->assertSame(1, app(TicketSorter::class)->sortWaiting());
        $this->assertSame(['Касса зависла'], ConversationCase::sole()->messages()->where('role', 'user')->get()->map->displayText()->all());
    }

    public function test_a_client_that_is_not_switched_on_gets_tickets_only_by_hand(): void
    {
        $this->fakeProviders([$this->claudeToolUse('sort_messages', ['tickets' => [['title' => 'Kassa', 'description' => 'Kassa qotdi.', 'messages' => [1]]]])]);
        $this->client->update(['auto_tickets' => false]);

        $this->postUpdate($this->bot, $this->telegramUpdate('Касса зависла', 1, self::GROUP));
        $this->postUpdate($this->bot, $this->telegramUpdate('Сейчас посмотрю', 2, self::GROUP + self::STAFF));
        $this->travel(1)->minutes();

        $this->assertSame(0, app(TicketSorter::class)->sortWaiting());
        $this->assertFalse(app(TicketSorter::class)->sort($this->chat->fresh()));
        $this->assertSame([], $this->claudeRequests(), 'Nothing is sent to the model for this client.');
        $this->assertSame(0, ConversationCase::count(), 'Messages are only recorded.');

        // A ticket a person opened collects what is written next, while it is the only open one.
        $ticket = ConversationCase::create([
            'workspace_id' => $this->bot->workspace_id, 'bot_id' => $this->bot->id, 'conversation_id' => $this->chat->id,
            'status' => 'open', 'topic' => 'Kassa qotdi', 'started_at' => now(), 'last_message_at' => now(),
        ]);
        $this->postUpdate($this->bot, $this->telegramUpdate('Всё ещё висит', 3, self::GROUP));
        $this->postUpdate($this->bot, $this->telegramUpdate('Перезагрузите', 4, self::GROUP + self::STAFF));

        $this->assertSame(2, $ticket->messages()->count());
        $this->assertNotNull($ticket->fresh()->first_staff_reply_at);

        // Switched on in the client form: the agent starts from the next message, not from the old ones.
        $admin = User::factory()->create();
        $admin->workspaces()->attach($this->bot->workspace_id, ['role' => 'admin']);
        $this->actingAs($admin);
        Livewire::test(ClientForm::class, ['company' => $this->client->uuid])
            ->assertSee('Create tickets automatically')
            ->set('autoTickets', true)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue($this->client->fresh()->auto_tickets);
        $this->assertSame(Message::max('id'), $this->chat->fresh()->sorted_until_message_id);
        $this->travel(1)->minutes();
        $this->assertSame(0, app(TicketSorter::class)->sortWaiting());
        $this->assertSame([], $this->claudeRequests());
    }
}
