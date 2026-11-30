<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Crm\TicketPresenter;
use App\Crm\TicketTracker;
use App\Enums\BotVariant;
use App\Enums\CaseStatus;
use App\Enums\ChatPurpose;
use App\Enums\ContactKind;
use App\Enums\ConversationSource;
use App\Livewire\Panel\Chats\Index as ChatIndex;
use App\Livewire\Panel\Clients\Form as ClientForm;
use App\Livewire\Panel\Clients\Index as ClientIndex;
use App\Livewire\Panel\Contacts\Index as ContactIndex;
use App\Livewire\Panel\Tickets\Index as TicketIndex;
use App\Livewire\Panel\Tickets\Show as TicketShow;
use App\Models\Bot;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\ConversationCase;
use App\Models\Message;
use App\Models\Position;
use App\Models\Tag;
use App\Models\User;
use App\Sandbox\SandboxChat;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\FakesBotProviders;
use Tests\TestCase;

class TicketsTest extends TestCase
{
    use FakesBotProviders;
    use RefreshDatabase;

    private const GROUP = ['chat' => ['id' => -500, 'type' => 'group', 'title' => 'Korzinka support']];

    private Bot $bot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bot = Bot::factory()->withPublishedPrompt()->create(['username' => 'test_bot']);
        $this->clientGroup();
        $this->fakeProviders([$this->claudeText('Проверьте ленту.'), $this->claudeText('Да.')]);
    }

    public function test_a_client_message_opens_a_ticket_and_the_next_ones_join_it(): void
    {
        $this->postUpdate($this->bot, $this->telegramUpdate('Касса не печатает чек', 1, self::GROUP));
        $this->postUpdate($this->bot, $this->telegramUpdate('Уже час стоим', 2, self::GROUP));

        $ticket = ConversationCase::sole();
        $this->assertSame(CaseStatus::Open, $ticket->status);
        $this->assertSame('Касса не печатает чек', $ticket->topic);
        $this->assertSame(2, $ticket->messages()->count());
        $this->assertNull($ticket->first_reply_at);
        $this->assertSame('777', $ticket->openedBy->external_id);
    }

    public function test_an_answer_of_our_employee_is_counted_and_makes_them_the_owner(): void
    {
        $staff = Contact::factory()->takingTickets()->create(['bot_id' => $this->bot->id, 'external_id' => '42', 'kind' => ContactKind::Staff]);

        $this->postUpdate($this->bot, $this->telegramUpdate('Сейчас посмотрю', 1, self::GROUP + ['from' => ['id' => 42]]));
        $this->assertSame(0, ConversationCase::count(), 'Our own talk does not open a ticket.');

        $this->postUpdate($this->bot, $this->telegramUpdate('Сканер не читает код', 2, self::GROUP));
        $this->postUpdate($this->bot, $this->telegramUpdate('Протрите стекло', 3, self::GROUP + ['from' => ['id' => 42]]));

        $ticket = ConversationCase::sole();
        $this->assertSame($staff->id, $ticket->assigned_contact_id);
        $this->assertNotNull($ticket->first_staff_reply_at);
        $this->assertNotNull($ticket->first_reply_at);
        $this->assertSame(2, $ticket->messages()->count());
    }

    public function test_the_answer_of_the_bot_joins_the_ticket_as_the_first_answer(): void
    {
        $this->postUpdate($this->bot, $this->telegramUpdate('Принтер печатает пустой чек'));

        $ticket = ConversationCase::sole();
        $this->assertNotNull($ticket->first_reply_at);
        $this->assertNull($ticket->first_staff_reply_at);
        $this->assertNull($ticket->assigned_contact_id);
        $this->assertSame(2, $ticket->messages()->count());
        $this->assertSame($ticket->id, Message::where('role', 'assistant')->sole()->case_id);
    }

    public function test_the_client_comes_from_the_group_and_people_in_it_get_no_type(): void
    {
        $company = $this->company();
        $location = $company->locations()->create(['workspace_id' => $company->workspace_id, 'name' => 'Chilonzor']);
        Conversation::where('external_chat_id', '-500')->update(['company_id' => $company->id, 'company_location_id' => $location->id]);

        $this->postUpdate($this->bot, $this->telegramUpdate('Весы не включаются', 1, self::GROUP));

        $ticket = ConversationCase::sole();
        $this->assertSame($company->id, $ticket->company_id);
        $this->assertSame($location->id, $ticket->company_location_id);

        $this->assertSame(ContactKind::Unknown, Contact::where('external_id', '777')->sole()->kind, 'A new person has no type until an admin sets one.');
    }

    public function test_one_client_has_several_groups_and_one_person_writes_in_groups_of_different_clients(): void
    {
        $korzinka = $this->company();
        $makro = Company::create(['workspace_id' => $this->bot->workspace_id, 'name' => 'Makro']);
        Conversation::where('external_chat_id', '-500')->update(['company_id' => $korzinka->id]);
        Conversation::factory()->group()->create(['bot_id' => $this->bot->id, 'external_chat_id' => '-501', 'company_id' => $korzinka->id]);
        Conversation::factory()->group()->create(['bot_id' => $this->bot->id, 'external_chat_id' => '-600', 'company_id' => $makro->id]);

        $this->postUpdate($this->bot, $this->telegramUpdate('Касса зависла', 1, self::GROUP));
        $this->postUpdate($this->bot, $this->telegramUpdate('Весы не включаются', 2, ['chat' => ['id' => -501, 'type' => 'group', 'title' => 'Korzinka Sergeli']]));
        $this->postUpdate($this->bot, $this->telegramUpdate('Сканер не читает', 3, ['chat' => ['id' => -600, 'type' => 'group', 'title' => 'Makro']]));

        $this->assertSame(3, ConversationCase::count(), 'Each group has its own ticket.');
        $this->assertSame(2, $korzinka->tickets()->count());
        $this->assertSame(2, $korzinka->conversations()->count());
        $this->assertSame($makro->id, ConversationCase::where('topic', 'Сканер не читает')->sole()->company_id, 'The ticket belongs to the client of the group it was written in.');

        $person = Contact::where('external_id', '777')->sole();
        $this->assertSame(1, Contact::count(), 'The same Telegram user is one contact in every group.');
        $this->assertSame(ContactKind::Unknown, $person->kind, 'Writing in client groups gives the person no type.');
    }

    public function test_a_new_group_waits_for_the_admin_who_creates_its_client_on_the_chats_page(): void
    {
        $makro = ['chat' => ['id' => -700, 'type' => 'group', 'title' => 'Makro Chilonzor']];
        $this->postUpdate($this->bot, $this->telegramUpdate('Касса зависла', 1, $makro));
        $this->postUpdate($this->bot, $this->telegramUpdate('Нужен мастер', 2));

        $chat = Conversation::where('external_chat_id', '-700')->sole();
        $this->assertSame(ChatPurpose::New, $chat->purpose);
        $this->assertSame(1, $chat->messages()->count(), 'The message is recorded.');
        $this->assertSame(0, Company::count(), 'Nobody creates a client but the admin.');
        $this->assertNull(ConversationCase::sole()->company_id, 'Only the private chat opened a ticket, and it has no client.');

        $this->actingAs($this->member('ceo'));
        Livewire::test(ChatIndex::class)->call('edit', $chat->id)->assertForbidden();

        $this->actingAs($this->member('admin'));
        $this->get('/panel/chats')->assertOk()->assertSee('1 new group waits for you')->assertSee('New, not sorted')->assertSee('Makro Chilonzor');

        Livewire::test(ChatIndex::class)
            ->call('edit', $chat->id)
            ->assertSet('editClientName', 'Makro Chilonzor')
            ->set('editClientName', '   ')
            ->call('createClient')
            ->assertHasErrors('editClientName')
            ->set('editClientName', 'Makro')
            ->call('createClient')
            ->assertHasNoErrors()
            ->assertSet('editPurpose', 'client')
            ->call('save')
            ->assertHasNoErrors();

        $client = Company::sole();
        $this->assertSame('Makro', $client->name);
        $this->assertFalse($client->auto_created);
        $this->assertSame($this->bot->workspace_id, $client->workspace_id);
        $this->assertSame(ChatPurpose::Client, $chat->fresh()->purpose);
        $this->assertSame($client->id, $chat->fresh()->company_id);

        $this->postUpdate($this->bot, $this->telegramUpdate('Весы не включаются', 3, $makro));
        $this->assertSame($client->id, ConversationCase::where('topic', 'Весы не включаются')->sole()->company_id, 'Tickets start once the chat is sorted.');

        // A second group of the same client: the same name gives the same client, not a twin.
        $this->postUpdate($this->bot, $this->telegramUpdate('Сканер', 4, ['chat' => ['id' => -701, 'type' => 'group', 'title' => 'Makro Sergeli']]));
        $second = Conversation::where('external_chat_id', '-701')->sole();

        Livewire::test(ChatIndex::class)->call('edit', $second->id)->set('editClientName', 'MAKRO')->call('createClient')->call('save')->assertHasNoErrors();

        $this->assertSame(1, Company::count());
        $this->assertSame($client->id, $second->fresh()->company_id);
        $this->get('/panel/chats')->assertDontSee('new group waits for you')->assertDontSee('new groups wait for you');
    }

    public function test_our_operators_group_is_recognised_and_other_own_groups_are_marked_by_the_admin(): void
    {
        $this->bot->update(['handoff_chat_id' => '-900']);
        $this->postUpdate($this->bot, $this->telegramUpdate('Кто возьмёт Korzinka?', 1, ['chat' => ['id' => -900, 'type' => 'group', 'title' => 'RSG operators']]));

        $this->assertSame(ChatPurpose::Operators, Conversation::where('external_chat_id', '-900')->sole()->purpose);

        // A management group the system cannot know about: it waits, and the admin marks it.
        $this->postUpdate($this->bot, $this->telegramUpdate('Где отчёт?', 2, ['chat' => ['id' => -901, 'type' => 'group', 'title' => 'RSG rahbariyat']]));
        $chat = Conversation::where('external_chat_id', '-901')->sole();

        $this->assertSame(ChatPurpose::New, $chat->purpose);
        $this->assertSame(0, Company::count());
        $this->assertSame(0, ConversationCase::count());

        // A client an older version made by itself from the group's name goes away when the chat stops using it.
        $automatic = Company::create(['workspace_id' => $this->bot->workspace_id, 'name' => 'RSG rahbariyat', 'auto_created' => true]);
        $chat->update(['purpose' => ChatPurpose::Client, 'company_id' => $automatic->id]);

        $this->actingAs($this->member('admin'));
        Livewire::test(ChatIndex::class)->call('edit', $chat->id)->set('editPurpose', 'management')->call('save')->assertHasNoErrors();

        $this->assertSame(0, Company::count());
        $this->assertSame(ChatPurpose::Management, $chat->fresh()->purpose);
        $this->assertNull($chat->fresh()->company_id);
    }

    public function test_everyone_in_the_workspace_reads_a_conversation_with_sender_ids_and_ticket_links(): void
    {
        Contact::factory()->takingTickets()->create(['bot_id' => $this->bot->id, 'external_id' => '42', 'kind' => ContactKind::Staff, 'first_name' => 'Jasur']);
        $this->postUpdate($this->bot, $this->telegramUpdate('Касса зависла', 1, self::GROUP));
        $this->postUpdate($this->bot, $this->telegramUpdate('Перезагрузите её', 2, self::GROUP + ['from' => ['id' => 42]]));
        $chat = Conversation::sole();
        $ticket = ConversationCase::sole();
        $foreign = Conversation::factory()->group()->create(['title' => 'Foreign group']);

        foreach (['operator', 'ceo', 'admin'] as $role) {
            $this->actingAs($this->member($role));

            $this->get('/panel/chats')->assertOk()->assertSee('Korzinka support')->assertDontSee('Foreign group');
            $this->get('/panel/chats/'.$chat->id)
                ->assertOk()
                ->assertSee('chat_id -500')
                ->assertSee('from_id 777')
                ->assertSee('from_id 42')
                ->assertSee('Касса зависла')
                ->assertSee('Перезагрузите её')
                ->assertSee('/panel/tickets/'.$ticket->uuid);
            $this->get('/panel/chats/'.$foreign->id)->assertNotFound();
        }

        $this->actingAs($this->member('operator'));
        Livewire::test(ChatIndex::class)->call('setVoice', $chat->id, '1')->assertForbidden();
    }

    public function test_no_ticket_opens_in_our_own_groups_or_in_test_chats(): void
    {
        Conversation::where('external_chat_id', '-500')->update(['purpose' => ChatPurpose::Management]);

        $this->postUpdate($this->bot, $this->telegramUpdate('Где отчёт за неделю?', 1, self::GROUP));

        $chat = app(SandboxChat::class);
        $chat->ask($chat->open($this->bot, ConversationSource::Test, 'tickets-test'), 'Привет', BotVariant::Live);

        $this->assertSame(0, ConversationCase::count());
    }

    public function test_after_a_closed_ticket_a_new_message_opens_a_new_one(): void
    {
        $this->postUpdate($this->bot, $this->telegramUpdate('Касса зависла', 1, self::GROUP));
        app(TicketTracker::class)->close(ConversationCase::sole());

        $this->postUpdate($this->bot, $this->telegramUpdate('Теперь сканер не работает', 2, self::GROUP));

        $this->assertSame(2, ConversationCase::count());
        $this->assertSame(1, ConversationCase::where('status', CaseStatus::Open)->count());
    }

    public function test_silent_tickets_are_closed_answered_as_solved_and_unanswered_as_left(): void
    {
        config(['bots.cases.silence_hours' => 24]);
        $this->postUpdate($this->bot, $this->telegramUpdate('Вопрос с ответом'));
        $this->postUpdate($this->bot, $this->telegramUpdate('Вопрос без ответа', 2, self::GROUP));
        $this->clientGroup(-600, 'Fresh');
        $this->postUpdate($this->bot, $this->telegramUpdate('Свежий вопрос', 3, ['chat' => ['id' => -600, 'type' => 'group', 'title' => 'Fresh'], 'from' => ['id' => 900]]));

        ConversationCase::where('topic', '!=', 'Свежий вопрос')->update(['last_message_at' => now()->subHours(25)]);

        $this->assertSame(2, app(TicketTracker::class)->closeSilent());

        $this->assertSame(CaseStatus::Resolved, ConversationCase::where('topic', 'Вопрос с ответом')->sole()->status);
        $left = ConversationCase::where('topic', 'Вопрос без ответа')->sole();
        $this->assertSame(CaseStatus::Abandoned, $left->status);
        $this->assertSame(TicketTracker::CLOSED_BY_SILENCE, $left->closed_reason);
        $this->assertNotNull($left->ended_at);
        $this->assertSame(CaseStatus::Open, ConversationCase::where('topic', 'Свежий вопрос')->sole()->status);
    }

    public function test_a_ticket_is_given_only_to_people_whose_position_takes_tickets(): void
    {
        $engineer = Contact::factory()->create(['bot_id' => $this->bot->id, 'external_id' => '42', 'kind' => ContactKind::Staff, 'first_name' => 'NoLogin']);
        // A login with a role decides nothing here: only the position does.
        $boss = Contact::factory()->withLogin('operator')->create(['bot_id' => $this->bot->id, 'external_id' => '43', 'kind' => ContactKind::Management, 'first_name' => 'Boss']);
        $boss->update(['position_id' => Position::create(['workspace_id' => $this->bot->workspace_id, 'name' => 'Management'])->id]);
        $head = Contact::factory()->takingTickets()->create(['bot_id' => $this->bot->id, 'external_id' => '44', 'kind' => ContactKind::Staff, 'first_name' => 'Head']);

        $this->postUpdate($this->bot, $this->telegramUpdate('Сканер не читает код', 1, self::GROUP));
        $this->postUpdate($this->bot, $this->telegramUpdate('Сейчас посмотрю', 2, self::GROUP + ['from' => ['id' => 42]]));
        $this->postUpdate($this->bot, $this->telegramUpdate('Держите в курсе', 3, self::GROUP + ['from' => ['id' => 43]]));

        // Their answers count as ours, but neither of them takes the ticket.
        $ticket = ConversationCase::sole();
        $this->assertNotNull($ticket->first_staff_reply_at);
        $this->assertNull($ticket->assigned_contact_id);

        $this->postUpdate($this->bot, $this->telegramUpdate('Беру на себя', 4, self::GROUP + ['from' => ['id' => 44]]));
        $this->assertSame($head->id, $ticket->fresh()->assigned_contact_id);

        // The list on the ticket page offers the same people, and nobody else can be put there by hand.
        $this->actingAs($this->member('operator'));
        $this->get('/panel/tickets/'.$ticket->uuid)->assertOk();
        $this->assertSame([$head->id], array_keys(TicketPresenter::assigneeOptions($ticket->workspace_id)));
        Livewire::test(TicketShow::class, ['ticket' => $ticket->uuid])->set('assignee', (string) $engineer->id)->call('assign')->assertForbidden();
        Livewire::test(TicketShow::class, ['ticket' => $ticket->uuid])->set('assignee', (string) $boss->id)->call('assign')->assertForbidden();
        $this->assertSame($head->id, $ticket->fresh()->assigned_contact_id);

        // A position switched off no longer takes tickets.
        $head->position->update(['is_active' => false]);
        $this->assertSame([], TicketPresenter::assigneeOptions($ticket->workspace_id));
    }

    public function test_an_operator_sees_the_queue_of_their_workspace_assigns_and_closes(): void
    {
        $this->postUpdate($this->bot, $this->telegramUpdate('Касса не печатает чек', 1, self::GROUP));
        $ticket = ConversationCase::sole();
        $staff = Contact::factory()->takingTickets()->create(['bot_id' => $this->bot->id, 'kind' => ContactKind::Staff]);
        $foreign = $this->foreignTicket();
        $operator = $this->member('operator');
        $this->actingAs($operator);

        $this->get('/panel/tickets')->assertOk()->assertSee('Касса не печатает чек')->assertDontSee('Foreign ticket');
        Livewire::test(TicketIndex::class)->set('status', 'resolved')->assertDontSee('Касса не печатает чек');
        Livewire::test(TicketIndex::class)->set('search', 'сканер')->assertDontSee('Касса не печатает чек');

        Livewire::test(TicketShow::class, ['ticket' => $ticket->uuid])
            ->set('assignee', (string) $staff->id)
            ->call('assign')
            ->assertHasNoErrors()
            ->call('close');

        $ticket->refresh();
        $this->assertSame($staff->id, $ticket->assigned_contact_id);
        $this->assertSame(CaseStatus::Resolved, $ticket->status);
        $this->assertSame(TicketTracker::CLOSED_BY_HAND, $ticket->closed_reason);
        $this->assertSame($operator->id, $ticket->closed_by_user_id);

        $this->get('/panel/tickets/'.$foreign->uuid)->assertNotFound();
        $this->get('/panel/tickets/'.$ticket->id)->assertNotFound();
        $this->get('/admin/tickets/'.$ticket->id)->assertRedirect('/panel/tickets/'.$ticket->uuid);
    }

    public function test_the_ticket_page_shows_the_chat_id_the_sender_ids_and_the_whole_chat(): void
    {
        Contact::factory()->takingTickets()->create(['bot_id' => $this->bot->id, 'external_id' => '42', 'kind' => ContactKind::Staff, 'first_name' => 'Jasur']);
        $this->postUpdate($this->bot, $this->telegramUpdate('Старый вопрос', 1, self::GROUP));
        app(TicketTracker::class)->close(ConversationCase::sole());
        $this->postUpdate($this->bot, $this->telegramUpdate('Касса не печатает чек', 2, self::GROUP));
        $this->postUpdate($this->bot, $this->telegramUpdate('Сейчас посмотрю', 3, self::GROUP + ['from' => ['id' => 42]]));
        $ticket = ConversationCase::orderByDesc('id')->firstOrFail();
        $this->actingAs($this->member('ceo'));

        $this->get('/panel/tickets/'.$ticket->uuid)
            ->assertOk()
            ->assertSee('chat_id -500')
            ->assertSee('from_id 777')
            ->assertSee('from_id 42')
            ->assertSee('Korzinka support')
            ->assertSee('Касса не печатает чек')
            ->assertSee('Сейчас посмотрю')
            ->assertDontSee('Старый вопрос')
            ->assertDontSee('Close the ticket');

        Livewire::test(TicketShow::class, ['ticket' => $ticket->uuid])
            ->set('wholeChat', true)
            ->assertSee('Старый вопрос')
            ->call('close')
            ->assertForbidden();

        $this->assertSame(CaseStatus::Open, $ticket->fresh()->status, 'The CEO only looks.');
    }

    public function test_a_client_is_created_with_locations_and_only_by_those_who_manage_the_workspace(): void
    {
        $this->actingAs($this->member('admin'));

        Livewire::test(ClientForm::class)
            ->set('name', '   ')
            ->call('save')
            ->assertHasErrors('name')
            ->assertSee('This field is required.')
            ->set('name', ' Korzinka ')
            ->set('phone', '+998 71 000 00 00')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect('/panel/clients');

        $company = Company::sole();
        $this->assertSame('Korzinka', $company->name);
        $this->assertSame('+998 71 000 00 00', $company->phone);
        $this->assertSame($this->bot->workspace_id, $company->workspace_id);

        Livewire::test(ClientForm::class, ['company' => $company->uuid])
            ->call('addLocation')
            ->call('save')
            ->assertHasErrors('locations.0.name')
            ->set('locations.0.name', ' Chilonzor ')
            ->set('locations.0.address', 'Bunyodkor 1')
            ->call('save')
            ->assertHasNoErrors();

        $location = $company->locations()->sole();
        $this->assertSame('Chilonzor', $location->name);
        $this->assertSame('Bunyodkor 1', $location->address);
        $this->assertSame($company->workspace_id, $location->workspace_id);

        $this->get('/panel/clients')->assertOk()->assertSee('Korzinka')->assertSee('Add a client');
        $this->get('/panel/clients/'.$company->uuid.'/edit')->assertOk()->assertSee('Chilonzor');
        $this->get('/admin/clients')->assertRedirect('/panel/clients');
        $this->get('/admin/clients/'.$company->uuid.'/edit')->assertRedirect('/panel/clients/'.$company->uuid.'/edit');
        $this->get('/admin/contacts')->assertRedirect('/panel/contacts');

        foreach (['operator', 'ceo'] as $role) {
            $this->actingAs($this->member($role));
            $this->get('/panel/clients/create')->assertForbidden();
            $this->get('/panel/clients/'.$company->uuid.'/edit')->assertForbidden();
            $this->get('/panel/clients')->assertOk()->assertSee('Korzinka')->assertDontSee('Add a client');
            Livewire::test(ClientIndex::class)->set('search', 'Makro')->assertDontSee('Korzinka')->assertSee('No clients match.');
        }
    }

    public function test_a_client_keeps_its_own_locations_and_shows_its_chats(): void
    {
        $this->postUpdate($this->bot, $this->telegramUpdate('Касса не печатает чек', 1, self::GROUP));
        $company = $this->company();
        Conversation::sole()->update(['company_id' => $company->id]);
        $kept = $company->locations()->create(['workspace_id' => $company->workspace_id, 'name' => 'Chilonzor']);
        $removed = $company->locations()->create(['workspace_id' => $company->workspace_id, 'name' => 'Yunusobod']);
        $other = $this->company()->locations()->create(['workspace_id' => $company->workspace_id, 'name' => 'Sergeli']);
        $foreign = Company::create(['workspace_id' => Bot::factory()->create()->workspace_id, 'name' => 'Foreign']);
        $this->actingAs($this->member('admin'));

        $this->get('/panel/clients/'.$company->uuid.'/edit')->assertOk()->assertSee('Korzinka support')->assertSee('chat_id -500');
        $this->get('/panel/clients/'.$foreign->uuid.'/edit')->assertNotFound();
        $this->get('/panel/clients')->assertDontSee('Foreign');

        Livewire::test(ClientForm::class, ['company' => $company->uuid])
            ->assertSet('locations.1.name', 'Yunusobod')
            ->call('removeLocation', 1)
            ->set('locations.0.name', 'Chilonzor 2')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('Chilonzor 2', $kept->fresh()->name);
        $this->assertNull($removed->fresh(), 'A location taken off the form is deleted on save.');

        Livewire::test(ClientForm::class, ['company' => $company->uuid])
            ->set('locations.0.id', $other->id)
            ->set('locations.0.name', 'Stolen')
            ->call('save')
            ->assertForbidden();

        $this->assertSame('Sergeli', $other->fresh()->name, 'A location of another client cannot be changed through this form.');

        Livewire::test(ClientForm::class)->set('workspace', (string) $foreign->workspace_id)->set('name', 'Intruder')->call('save')->assertForbidden();
        $this->assertSame(0, Company::where('name', 'Intruder')->count(), 'A workspace the person does not manage is refused.');
    }

    public function test_a_chat_is_linked_to_a_client_and_its_open_ticket_follows(): void
    {
        $this->postUpdate($this->bot, $this->telegramUpdate('Касса не печатает чек', 1, self::GROUP));
        $chat = Conversation::sole();
        $company = $this->company();
        $location = $company->locations()->create(['workspace_id' => $company->workspace_id, 'name' => 'Chilonzor']);
        $foreign = Company::create(['workspace_id' => Bot::factory()->create()->workspace_id, 'name' => 'Foreign']);
        $this->actingAs($this->member('admin'));

        Livewire::test(ChatIndex::class)
            ->call('edit', $chat->id)
            ->set('editCompany', (string) $company->id)
            ->set('editLocation', (string) $location->id)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame($company->id, $chat->fresh()->company_id);
        $this->assertSame($location->id, ConversationCase::sole()->company_location_id);

        Livewire::test(ChatIndex::class)->call('edit', $chat->id)->set('editCompany', (string) $foreign->id)->call('save')->assertForbidden();
        $this->assertSame($company->id, $chat->fresh()->company_id, 'A client of another workspace is refused.');

        Livewire::test(ChatIndex::class)->call('edit', $chat->id)->set('editPurpose', 'operators')->call('save');

        $this->assertSame(ChatPurpose::Operators, $chat->fresh()->purpose);
        $this->assertNull($chat->fresh()->company_id);
    }

    public function test_an_admin_adds_tags_puts_several_on_one_chat_and_filters_chats_and_tickets_by_them(): void
    {
        $this->clientGroup(-600, 'Makro support');
        $this->postUpdate($this->bot, $this->telegramUpdate('Нужно 20 сканеров', 1, self::GROUP));
        $this->postUpdate($this->bot, $this->telegramUpdate('Касса зависла', 2, ['chat' => ['id' => -600, 'type' => 'group', 'title' => 'Makro support']]));
        $chat = Conversation::where('external_chat_id', '-500')->sole();
        $this->actingAs($this->member('admin'));

        Livewire::test(ChatIndex::class)
            ->set('newTag', ' Distribyutor ')->call('addTag')->assertHasNoErrors()
            ->set('newTag', 'Buyurtmalar')->call('addTag')
            ->set('newTag', 'distribyutor')->call('addTag')->assertHasErrors('newTag')
            ->set('newTag', '')->call('addTag')->assertHasErrors('newTag');

        $distributor = Tag::where('name', 'Distribyutor')->sole();
        $orders = Tag::where('name', 'Buyurtmalar')->sole();
        $this->assertSame(2, Tag::count());

        Livewire::test(ChatIndex::class)
            ->call('edit', $chat->id)
            ->set('editTags', [(string) $distributor->id, (string) $orders->id])
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(['Buyurtmalar', 'Distribyutor'], $chat->fresh()->tags->pluck('name')->all(), 'One chat carries several tags.');

        Livewire::test(ChatIndex::class)->set('tag', (string) $orders->id)->assertSee('Korzinka support')->assertDontSee('Makro support');
        Livewire::test(TicketIndex::class)->set('tag', (string) $orders->id)->assertSee('Нужно 20 сканеров')->assertDontSee('Касса зависла');
        $this->get('/panel/tickets/'.ConversationCase::where('topic', 'Нужно 20 сканеров')->sole()->uuid)->assertSee('Distribyutor');

        $foreign = Tag::create(['workspace_id' => Bot::factory()->create()->workspace_id, 'name' => 'Foreign tag']);
        Livewire::test(ChatIndex::class)->call('edit', $chat->id)->set('editTags', [(string) $foreign->id])->call('save')->assertForbidden();
        Livewire::test(ChatIndex::class)->call('removeTag', $foreign->id)->assertNotFound();

        Livewire::test(ChatIndex::class)->call('removeTag', $orders->id);
        $this->assertSame(['Distribyutor'], $chat->fresh()->tags->pluck('name')->all(), 'A deleted tag leaves every chat.');

        $this->actingAs($this->member('ceo'));
        Livewire::test(ChatIndex::class)->set('newTag', 'X')->call('addTag')->assertForbidden();
    }

    public function test_an_admin_marks_a_person_as_our_employee_and_others_only_look(): void
    {
        $this->postUpdate($this->bot, $this->telegramUpdate('Касса не печатает чек', 1, self::GROUP));
        $contact = Contact::where('external_id', '777')->sole();
        $foreign = Contact::factory()->create(['first_name' => 'Stranger']);
        $this->actingAs($this->member('admin'));

        $this->get('/panel/contacts')
            ->assertOk()
            ->assertSee('from_id 777')
            ->assertSee('Korzinka support')
            ->assertSee('Set who this is')
            ->assertDontSee('Stranger');

        Livewire::test(ContactIndex::class)
            ->call('edit', $contact->id)
            ->assertSet('editKind', 'unknown')
            ->set('editKind', 'staff')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Saved');

        $this->assertSame(ContactKind::Staff, $contact->fresh()->kind);

        Livewire::test(ContactIndex::class)->set('kind', 'client')->assertDontSee('from_id 777');
        Livewire::test(ContactIndex::class)->set('kind', 'staff')->assertSee('from_id 777');
        Livewire::test(ContactIndex::class)->set('search', 'nobody-by-this-name')->assertSee('No contacts match.');

        Livewire::test(ContactIndex::class)->call('edit', $contact->id)->set('editKind', 'boss')->call('save')->assertStatus(422);
        Livewire::test(ContactIndex::class)->call('edit', $foreign->id)->assertNotFound();

        foreach (['operator', 'ceo'] as $role) {
            $this->actingAs($this->member($role));
            $this->get('/panel/contacts')->assertOk()->assertSee('from_id 777')->assertDontSee('Set who this is');
            Livewire::test(ContactIndex::class)->call('edit', $contact->id)->assertForbidden();
            Livewire::test(ContactIndex::class)->set('editing', $contact->id)->set('editKind', 'client')->call('save')->assertForbidden();
        }

        $this->assertSame(ContactKind::Staff, $contact->fresh()->kind, 'Only an admin changes who a person is.');
    }

    private function company(): Company
    {
        return Company::create(['workspace_id' => $this->bot->workspace_id, 'name' => 'Korzinka']);
    }

    private function foreignTicket(): ConversationCase
    {
        $chat = Conversation::factory()->group()->create();

        return ConversationCase::create([
            'workspace_id' => $chat->workspace_id, 'bot_id' => $chat->bot_id, 'conversation_id' => $chat->id,
            'status' => CaseStatus::Open, 'topic' => 'Foreign ticket', 'started_at' => now(), 'last_message_at' => now(),
        ]);
    }

    private function member(string $role): User
    {
        $user = User::factory()->create();
        $user->workspaces()->attach($this->bot->workspace_id, ['role' => $role]);

        return $user;
    }

    /**
     * A group an admin has already marked as a client chat. A group nobody sorted opens no tickets.
     */
    private function clientGroup(int $chatId = -500, string $title = 'Korzinka support'): Conversation
    {
        return Conversation::factory()->group()->create([
            'bot_id' => $this->bot->id, 'external_chat_id' => (string) $chatId, 'title' => $title, 'purpose' => ChatPurpose::Client,
        ]);
    }
}
