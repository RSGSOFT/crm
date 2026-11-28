<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Crm\TicketSorter;
use App\Enums\ChatPurpose;
use App\Enums\CompanyType;
use App\Livewire\Panel\Clients\Form as ClientForm;
use App\Livewire\Panel\Clients\Index as ClientIndex;
use App\Models\Bot;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\ConversationCase;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\FakesBotProviders;
use Tests\TestCase;

/**
 * A company is a client, a partner, a supplier or a distributor. Tickets open by themselves only for clients.
 */
class CompanyTypeTest extends TestCase
{
    use FakesBotProviders;
    use RefreshDatabase;

    private const GROUP = ['chat' => ['id' => -500, 'type' => 'group', 'title' => 'Artel orders']];

    private Bot $bot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bot = Bot::factory()->withPublishedPrompt()->create(['username' => 'test_bot']);
        $this->fakeProviders();
    }

    public function test_an_admin_sets_the_type_and_the_list_is_filtered_by_it(): void
    {
        $admin = User::factory()->create();
        $admin->workspaces()->attach($this->bot->workspace_id, ['role' => 'admin']);
        $this->actingAs($admin);

        Company::create(['workspace_id' => $this->bot->workspace_id, 'name' => 'Korzinka']);

        Livewire::test(ClientForm::class)
            ->assertSet('type', 'client')
            ->assertSee('Create tickets automatically')
            ->set('name', 'Artel')
            ->set('autoTickets', true)
            ->set('type', 'partner')
            ->assertDontSee('Create tickets automatically')
            ->call('save')
            ->assertHasNoErrors();

        $partner = Company::where('name', 'Artel')->sole();
        $this->assertSame(CompanyType::Partner, $partner->type);
        $this->assertFalse($partner->auto_tickets, 'Tickets by themselves are only for clients.');
        $this->assertSame(CompanyType::Client, Company::where('name', 'Korzinka')->sole()->type, 'Companies that existed before are clients.');

        Livewire::test(ClientForm::class, ['company' => $partner->uuid])->assertSet('type', 'partner')->set('type', 'nonsense')->call('save')->assertHasErrors('type');

        Livewire::test(ClientIndex::class)->assertSee('Artel')->assertSee('Korzinka')->set('type', 'partner')->assertSee('Artel')->assertDontSee('Korzinka');
    }

    public function test_no_ticket_opens_by_itself_in_a_chat_of_a_partner_in_either_mode(): void
    {
        $partner = Company::create(['workspace_id' => $this->bot->workspace_id, 'name' => 'Artel', 'type' => 'partner', 'auto_tickets' => true]);
        $chat = Conversation::factory()->group()->create([
            'bot_id' => $this->bot->id, 'external_chat_id' => '-500', 'purpose' => ChatPurpose::Client, 'company_id' => $partner->id,
        ]);

        // The simple rule: a client's message would open a ticket; a partner's does not.
        config(['bots.cases.auto_sort' => false]);
        $this->postUpdate($this->bot, $this->telegramUpdate('Нужно 50 весов к пятнице', 1, self::GROUP));
        $this->assertSame(0, ConversationCase::count());

        // The sorting agent: not for partners, even with the box ticked in the database.
        config(['bots.cases.auto_sort' => true, 'bots.cases.sort_quiet_seconds' => 0]);
        $this->travel(1)->minutes();
        $this->assertSame(0, app(TicketSorter::class)->sortWaiting());
        $this->assertFalse($chat->fresh()->createsTicketsAutomatically());
        $this->assertSame([], $this->claudeRequests());

        // A ticket made by hand still collects what is written next.
        $ticket = ConversationCase::create([
            'workspace_id' => $this->bot->workspace_id, 'bot_id' => $this->bot->id, 'conversation_id' => $chat->id, 'company_id' => $partner->id,
            'status' => 'open', 'topic' => '50 ta tarozi', 'started_at' => now(), 'last_message_at' => now(),
        ]);
        $this->postUpdate($this->bot, $this->telegramUpdate('Когда отгрузка?', 2, self::GROUP));
        $this->assertSame(1, $ticket->messages()->count());
    }
}
