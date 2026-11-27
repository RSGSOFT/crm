<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Crm\TicketTracker;
use App\Enums\BotVariant;
use App\Enums\CaseStatus;
use App\Enums\ChatPurpose;
use App\Enums\ContactKind;
use App\Enums\ConversationSource;
use App\Filament\Resources\Companies\Pages\CreateCompany;
use App\Filament\Resources\Companies\Pages\EditCompany;
use App\Filament\Resources\Contacts\Pages\ListContacts;
use App\Livewire\Panel\Chats\Index as ChatIndex;
use App\Livewire\Panel\Tickets\Index as TicketIndex;
use App\Livewire\Panel\Tickets\Show as TicketShow;
use App\Models\Bot;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\ConversationCase;
use App\Models\Message;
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
        $staff = Contact::factory()->create(['bot_id' => $this->bot->id, 'external_id' => '42', 'kind' => ContactKind::Staff]);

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

    public function test_the_client_comes_from_the_group_and_people_in_it_become_its_employees(): void
    {
        $company = $this->company();
        $location = $company->locations()->create(['workspace_id' => $company->workspace_id, 'name' => 'Chilonzor']);
        Conversation::factory()->group()->create([
            'bot_id' => $this->bot->id, 'external_chat_id' => '-500', 'company_id' => $company->id, 'company_location_id' => $location->id,
        ]);

        $this->postUpdate($this->bot, $this->telegramUpdate('Весы не включаются', 1, self::GROUP));

        $ticket = ConversationCase::sole();
        $this->assertSame($company->id, $ticket->company_id);
        $this->assertSame($location->id, $ticket->company_location_id);

        $contact = Contact::where('external_id', '777')->sole();
        $this->assertSame($company->id, $contact->company_id);
        $this->assertSame(ContactKind::Client, $contact->kind);
    }

    public function test_one_client_has_several_groups_and_one_person_writes_in_groups_of_different_clients(): void
    {
        $korzinka = $this->company();
        $makro = Company::create(['workspace_id' => $this->bot->workspace_id, 'name' => 'Makro']);
        Conversation::factory()->group()->create(['bot_id' => $this->bot->id, 'external_chat_id' => '-500', 'company_id' => $korzinka->id]);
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
        $this->assertSame($korzinka->id, $person->company_id, 'The person stays with the client of the first group they wrote in.');
    }

    public function test_in_a_private_chat_the_client_comes_from_the_person(): void
    {
        $company = $this->company();
        Contact::factory()->create(['bot_id' => $this->bot->id, 'external_id' => '777', 'company_id' => $company->id, 'kind' => ContactKind::Client]);

        $this->postUpdate($this->bot, $this->telegramUpdate('Нужен мастер'));

        $this->assertSame($company->id, ConversationCase::sole()->company_id);
    }

    public function test_no_ticket_opens_in_our_own_groups_or_in_test_chats(): void
    {
        Conversation::factory()->group()->create(['bot_id' => $this->bot->id, 'external_chat_id' => '-500', 'purpose' => ChatPurpose::Management]);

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

    public function test_an_operator_sees_the_queue_of_their_workspace_assigns_and_closes(): void
    {
        $this->postUpdate($this->bot, $this->telegramUpdate('Касса не печатает чек', 1, self::GROUP));
        $ticket = ConversationCase::sole();
        $staff = Contact::factory()->create(['bot_id' => $this->bot->id, 'kind' => ContactKind::Staff]);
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
        Contact::factory()->create(['bot_id' => $this->bot->id, 'external_id' => '42', 'kind' => ContactKind::Staff, 'first_name' => 'Jasur']);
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

        Livewire::test(CreateCompany::class)
            ->fillForm(['name' => ' Korzinka ', 'phone' => '+998 71 000 00 00'])
            ->call('create')
            ->assertHasNoFormErrors();

        $company = Company::sole();
        $this->assertSame('Korzinka', $company->name);
        $this->assertSame($this->bot->workspace_id, $company->workspace_id);

        Livewire::test(EditCompany::class, ['record' => $company->getRouteKey()])
            ->set('data.locations', [['name' => 'Chilonzor', 'address' => 'Bunyodkor 1']])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Chilonzor', $company->locations()->sole()->name);
        $this->assertSame($company->workspace_id, $company->locations()->sole()->workspace_id);

        $this->actingAs($this->member('operator'));
        $this->get('/admin/clients/create')->assertForbidden();
        $this->get('/admin/clients')->assertOk()->assertSee('Korzinka');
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

    public function test_a_person_is_marked_as_our_employee_or_linked_to_a_client(): void
    {
        $company = $this->company();
        $contact = Contact::factory()->create(['bot_id' => $this->bot->id]);
        $this->actingAs($this->member('admin'));

        Livewire::test(ListContacts::class)
            ->callTableAction('role', $contact, ['kind' => 'client', 'company_id' => $company->id])
            ->assertHasNoTableActionErrors();

        $this->assertSame($company->id, $contact->fresh()->company_id);

        Livewire::test(ListContacts::class)->callTableAction('role', $contact, ['kind' => 'staff', 'company_id' => $company->id]);

        $this->assertSame(ContactKind::Staff, $contact->fresh()->kind);
        $this->assertNull($contact->fresh()->company_id, 'Our employee belongs to no client.');

        $this->actingAs($this->member('operator'));
        Livewire::test(ListContacts::class)->assertTableActionHidden('role', $contact);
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
}
