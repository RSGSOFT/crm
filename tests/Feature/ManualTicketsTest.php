<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Crm\TicketTracker;
use App\Enums\CaseStatus;
use App\Enums\ChatPurpose;
use App\Enums\ContactKind;
use App\Livewire\Panel\Chats\Index as ChatIndex;
use App\Livewire\Panel\Chats\Show as ChatShow;
use App\Livewire\Panel\Tickets\Show as TicketShow;
use App\Models\Bot;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\ConversationCase;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Support\FakesBotProviders;
use Tests\TestCase;

/**
 * A person starts a ticket by hand on the conversation page: picks the
 * messages, the model proposes a title and a description, the person confirms.
 */
class ManualTicketsTest extends TestCase
{
    use FakesBotProviders;
    use RefreshDatabase;

    private const GROUP = ['chat' => ['id' => -500, 'type' => 'group', 'title' => 'Korzinka support']];

    private Bot $bot;

    private Conversation $chat;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bot = Bot::factory()->withPublishedPrompt()->create(['username' => 'test_bot']);
        Contact::factory()->takingTickets()->create(['bot_id' => $this->bot->id, 'external_id' => '42', 'kind' => ContactKind::Staff]);
        $this->chat = Conversation::factory()->group()->create([
            'bot_id' => $this->bot->id, 'external_chat_id' => '-500', 'title' => 'Korzinka support', 'purpose' => ChatPurpose::Client,
        ]);
    }

    public function test_start_ticket_lets_the_model_propose_tickets_and_the_person_accepts_them_one_by_one(): void
    {
        $this->fakeProviders([$this->claudeToolUse('propose_tickets', ['tickets' => [
            ['title' => 'Tarozi yonmayapti', 'description' => 'Tarozi yonmayapti. Xodim ko‘rib chiqmoqda.', 'messages' => [1, 2]],
            ['title' => 'Ikkinchi kassaga skaner kerak', 'description' => 'Mijoz yana bitta skaner so‘rayapti. Model aytilmagan.', 'messages' => [3]],
            ['title' => 'Our own talk', 'description' => 'No customer here.', 'messages' => [2, 99]],
        ]])]);
        [$scale, $answer, $scanner] = $this->talk();

        $old = ConversationCase::sole();
        $this->assertSame(3, $old->messages()->count(), 'By the simple rule everything fell into one ticket.');

        $this->actingAs($this->member('operator'));
        $this->get('/panel/chats/'.$this->chat->id)->assertOk()->assertSee('Start ticket')->assertSee('Create ticket');

        $page = Livewire::test(ChatShow::class, ['chat' => $this->chat->id])
            ->call('startTicket', $scale->id)
            ->assertSee('Tickets proposed by Claude')
            ->assertSee('Left to decide: 2')
            ->assertSet('proposals.0.messages', [$scale->id, $answer->id])
            ->assertSet('proposals.1.messages', [$scanner->id])
            ->call('acceptProposals')
            ->assertSee('Tick at least one proposal first.')
            ->set('checked', ['1'])
            ->set('proposals.1.title', 'Ikkinchi kassaga skaner')
            ->call('acceptProposals')
            ->assertSee('is created')
            ->assertSee('Left to decide: 1');

        $request = $this->claudeRequests()[0];
        $this->assertSame(config('bots.cases.draft_model'), $request['model']);
        $this->assertStringContainsString('<message n="1" from="customer">', $request['messages'][0]['content']);
        $this->assertStringContainsString('<message n="2" from="our_employee">', $request['messages'][0]['content']);

        $second = ConversationCase::where('topic', 'Ikkinchi kassaga skaner')->sole();
        $this->assertStringContainsString('Model aytilmagan', $second->summary);
        $this->assertSame($scanner->contact_id, $second->opened_by_contact_id);
        $this->assertSame($second->id, $scanner->fresh()->case_id, 'The message now belongs to the new ticket.');
        $this->assertSame($old->id, $scale->fresh()->case_id);

        $page->set('checked', ['0'])->call('acceptProposals')->assertSee('Every proposal is decided.')->assertSet('proposals', []);

        $first = ConversationCase::where('topic', 'Tarozi yonmayapti')->sole();
        $this->assertSame(3, $first->messages()->count(), 'Two messages of the chat and the line that tells the chat about the ticket.');
        $this->assertSame($answer->contact_id, $first->assigned_contact_id, 'Our employee who answered owns the ticket.');
        $this->assertNotNull($first->first_staff_reply_at);
        $this->assertNull(ConversationCase::find($old->id), 'The old ticket was left empty and is gone.');
        $this->assertSame(2, ConversationCase::count());
        $this->assertSame(CaseStatus::Open, $first->status);

        // The group is told about each new ticket, as a reply to the client's first message of it.
        $told = Http::recorded(fn (Request $request): bool => str_contains($request->url(), 'sendMessage'))->map(fn (array $pair): array => $pair[0]->data())->values();
        $this->assertCount(2, $told);
        $this->assertSame('-500', (string) $told[0]['chat_id']);
        $this->assertSame('Обращение №'.$second->id.' создано: «Ikkinchi kassaga skaner»', $told[0]['text'], 'In the Telegram language of the person who opened it.');
        $this->assertSame((string) $scanner->external_message_id, (string) ($told[0]['reply_parameters']['message_id'] ?? $told[0]['reply_to_message_id'] ?? ''));
        $this->assertStringContainsString('«Tarozi yonmayapti»', $told[1]['text']);
        $this->assertNull($second->fresh()->first_reply_at, 'The line about the ticket is not counted as an answer.');
        $this->assertSame(3, $first->messages()->count(), 'It is kept in the conversation under its ticket.');

        $this->get('/panel/tickets/'.$second->uuid)->assertOk()->assertSee('Problem description')->assertSee('Model aytilmagan');
    }

    public function test_several_ticked_proposals_merge_into_one_ticket_and_one_can_be_dismissed(): void
    {
        $this->fakeProviders([$this->claudeToolUse('propose_tickets', ['tickets' => [
            ['title' => 'Tarozi yonmayapti', 'description' => 'Tarozi yonmayapti.', 'messages' => [1, 2]],
            ['title' => 'Skaner kerak', 'description' => 'Yana bitta skaner kerak.', 'messages' => [3]],
            ['title' => 'Rahmat', 'description' => 'Mijoz rahmat aytdi.', 'messages' => [4]],
        ]])]);
        [$scale, $answer, $scanner] = $this->talk();
        $this->postUpdate($this->bot, $this->telegramUpdate('Rahmat', 4, self::GROUP));
        $thanks = Message::where('conversation_id', $this->chat->id)->orderByDesc('id')->firstOrFail();

        $this->actingAs($this->member('admin'));

        Livewire::test(ChatShow::class, ['chat' => $this->chat->id])
            ->call('startTicket', $scale->id)
            ->assertSee('Left to decide: 3')
            ->set('checked', ['0', '1'])
            ->assertSee('Merge into one ticket')
            ->call('acceptProposals')
            ->assertSee('Left to decide: 1')
            ->set('checked', ['0'])
            ->call('dismissProposals')
            ->assertSee('Every proposal is decided.')
            ->assertSet('proposals', []);

        $merged = ConversationCase::where('topic', 'Tarozi yonmayapti')->sole();
        $this->assertSame([$scale->id, $answer->id, $scanner->id], $merged->messages()->where('role', 'user')->orderBy('id')->pluck('id')->all());
        $this->assertSame("Tarozi yonmayapti.\n\nYana bitta skaner kerak.", $merged->summary);
        $this->assertNotSame($merged->id, $thanks->fresh()->case_id, 'A dismissed proposal creates nothing.');
        $this->assertSame(0, ConversationCase::where('topic', 'Rahmat')->count());
    }

    public function test_after_a_ticket_is_started_from_a_message_earlier_messages_cannot_start_one(): void
    {
        $this->fakeProviders([
            $this->claudeToolUse('propose_tickets', ['tickets' => [['title' => 'Skaner kerak', 'description' => 'Skaner kerak.', 'messages' => [1]]]]),
            $this->claudeToolUse('propose_tickets', ['tickets' => []]),
        ]);
        [$scale, , $scanner] = $this->talk();

        $this->actingAs($this->member('operator'));

        Livewire::test(ChatShow::class, ['chat' => $this->chat->id])
            ->call('startTicket', $scanner->id)
            ->set('checked', ['0'])
            ->call('acceptProposals')
            ->assertSee('Every proposal is decided.');

        $this->assertSame($scanner->id, $this->chat->fresh()->tickets_from_message_id);

        Livewire::test(ChatShow::class, ['chat' => $this->chat->id])->call('startTicket', $scale->id)->assertForbidden();
        $this->assertCount(1, $this->claudeRequests(), 'An earlier message is not sent to the model again.');

        // The same message and later ones can still be started; with nothing found, nothing opens.
        Livewire::test(ChatShow::class, ['chat' => $this->chat->id])
            ->call('startTicket', $scanner->id)
            ->assertSee('Claude found no problem or request in these messages.')
            ->assertSet('proposals', []);
    }

    public function test_when_the_model_fails_the_person_writes_the_ticket_by_hand(): void
    {
        $this->fakeProviders([$this->claudeText('I would rather chat.')]);
        [$scale, $answer, $scanner] = $this->talk();

        $this->actingAs($this->member('operator'));

        Livewire::test(ChatShow::class, ['chat' => $this->chat->id])
            ->call('startTicket', $scale->id)
            ->assertSet('proposals', [])
            ->assertSet('ticketForm', true)
            ->assertSet('picked', [(string) $scale->id, (string) $answer->id, (string) $scanner->id])
            ->assertSee('Claude did not answer')
            ->call('saveTicket')
            ->assertHasErrors('ticketTitle')
            ->set('ticketTitle', 'Tarozi yonmayapti')
            ->call('saveTicket')
            ->assertHasNoErrors();

        $this->assertSame('Tarozi yonmayapti', ConversationCase::sole()->topic);
        $this->assertNull(ConversationCase::sole()->summary);
    }

    public function test_fill_with_claude_drafts_one_title_for_the_ticked_messages(): void
    {
        $this->fakeProviders([$this->claudeToolUse('draft_ticket', ['title' => 'Skaner kerak', 'description' => 'Ikkinchi kassaga skaner kerak.'])]);
        [, , $scanner] = $this->talk();

        $this->actingAs($this->member('operator'));

        Livewire::test(ChatShow::class, ['chat' => $this->chat->id])
            ->call('createTicket')
            ->set('picked', [(string) $scanner->id])
            ->call('fillWithClaude')
            ->assertSet('ticketTitle', 'Skaner kerak')
            ->assertSee('Claude filled in the title and the description')
            ->call('saveTicket')
            ->assertHasNoErrors();

        $this->assertSame([$scanner->id], ConversationCase::where('topic', 'Skaner kerak')->sole()->messages()->where('role', 'user')->pluck('id')->all());
        $this->assertStringNotContainsString('Весы не включаются', $this->claudeRequests()[0]['messages'][0]['content'], 'Only the ticked messages are sent.');
    }

    public function test_create_ticket_opens_an_empty_form_and_needs_a_message_of_the_client(): void
    {
        $this->fakeProviders();
        [$scale, $answer] = $this->talk();
        $foreign = Message::factory()->create();

        $this->actingAs($this->member('operator'));

        $page = Livewire::test(ChatShow::class, ['chat' => $this->chat->id])
            ->call('createTicket')
            ->assertSet('ticketForm', true)
            ->assertSet('picked', [])
            ->set('ticketTitle', 'Our own talk')
            ->set('picked', [(string) $answer->id, (string) $foreign->id])
            ->call('fillWithClaude')
            ->assertSee('Tick at least one message of the client first.')
            ->call('saveTicket')
            ->assertSee('Tick at least one message of the client first.');

        $this->assertSame(1, ConversationCase::where('conversation_id', $this->chat->id)->count(), 'Our own words are never the reason for a ticket.');
        $this->assertSame([], $this->claudeRequests(), 'Nothing is sent to the model without a message of the client.');

        $page->set('picked', [(string) $scale->id, (string) $foreign->id])->call('saveTicket')->assertHasNoErrors();

        $ticket = ConversationCase::where('topic', 'Our own talk')->sole();
        $this->assertSame([$scale->id], $ticket->messages()->where('role', 'user')->pluck('id')->all(), 'A message of another chat is ignored.');
    }

    public function test_only_people_who_work_tickets_start_one_and_only_in_a_client_chat(): void
    {
        $this->fakeProviders();
        [$scale, $answer] = $this->talk();

        $this->actingAs($this->member('ceo'));
        $this->get('/panel/chats/'.$this->chat->id)->assertOk()->assertDontSee('Start ticket')->assertDontSee('Create ticket');
        Livewire::test(ChatShow::class, ['chat' => $this->chat->id])->call('startTicket', $scale->id)->assertForbidden();
        Livewire::test(ChatShow::class, ['chat' => $this->chat->id])->call('createTicket')->assertForbidden();
        Livewire::test(ChatShow::class, ['chat' => $this->chat->id])->set('picked', [(string) $scale->id])->set('ticketTitle', 'x')->call('saveTicket')->assertForbidden();

        $this->actingAs($this->member('operator'));
        Livewire::test(ChatShow::class, ['chat' => $this->chat->id])->call('startTicket', $answer->id)->assertForbidden();

        // A message a closed ticket already holds stays there.
        app(TicketTracker::class)->close(ConversationCase::sole());
        Livewire::test(ChatShow::class, ['chat' => $this->chat->id])->call('startTicket', $scale->id)->assertNotFound();

        // Our own group: no tickets at all.
        $this->chat->update(['purpose' => ChatPurpose::Management]);
        $this->get('/panel/chats/'.$this->chat->id)->assertOk()->assertDontSee('Start ticket')->assertDontSee('Create ticket');
        Livewire::test(ChatShow::class, ['chat' => $this->chat->id])->call('createTicket')->assertForbidden();

        $this->assertSame(1, ConversationCase::count());
        $this->assertSame([], $this->claudeRequests());
    }

    public function test_two_tickets_of_one_chat_are_joined_and_tickets_of_other_chats_never(): void
    {
        $this->fakeProviders([$this->claudeToolUse('propose_tickets', ['tickets' => [
            ['title' => 'Skaner kerak', 'description' => 'Yana bitta skaner kerak.', 'messages' => [1]],
        ]])]);
        $client = Company::create(['workspace_id' => $this->bot->workspace_id, 'name' => 'Korzinka']);
        $this->chat->update(['company_id' => $client->id]);
        Conversation::factory()->group()->create(['bot_id' => $this->bot->id, 'external_chat_id' => '-501', 'title' => 'Korzinka Sergeli', 'company_id' => $client->id]);

        [$scale, $answer, $scanner] = $this->talk();
        $this->postUpdate($this->bot, $this->telegramUpdate('Касса зависла', 4, ['chat' => ['id' => -501, 'type' => 'group', 'title' => 'Korzinka Sergeli']]));

        $this->actingAs($this->member('operator'));
        Livewire::test(ChatShow::class, ['chat' => $this->chat->id])->call('startTicket', $scanner->id)->set('checked', ['0'])->call('acceptProposals');

        $first = ConversationCase::where('topic', 'Весы не включаются')->sole();
        $second = ConversationCase::where('topic', 'Skaner kerak')->sole();
        $otherChat = ConversationCase::where('topic', 'Касса зависла')->sole();

        $this->get('/panel/tickets/'.$first->uuid)->assertOk()->assertSee('Join another ticket into this one')->assertSee('Skaner kerak')->assertDontSee('Касса зависла');

        Livewire::test(TicketShow::class, ['ticket' => $first->uuid])->set('mergeWith', (string) $otherChat->id)->call('merge')->assertForbidden();
        $this->assertNotNull($otherChat->fresh(), 'A ticket of another chat is never joined, even of the same client.');

        $this->actingAs($this->member('ceo'));
        Livewire::test(TicketShow::class, ['ticket' => $first->uuid])->set('mergeWith', (string) $second->id)->call('merge')->assertForbidden();

        $this->actingAs($this->member('operator'));
        Livewire::test(TicketShow::class, ['ticket' => $first->uuid])
            ->set('mergeWith', (string) $second->id)
            ->call('merge')
            ->assertSee('is joined into this one')
            ->assertSee('И ещё нужен сканер на вторую кассу');

        $this->assertNull($second->fresh());
        $first->refresh();
        $this->assertSame([$scale->id, $answer->id, $scanner->id], $first->messages()->where('role', 'user')->orderBy('id')->pluck('id')->all());
        $this->assertSame('Yana bitta skaner kerak.', $first->summary);
        $this->assertSame($answer->contact_id, $first->assigned_contact_id);
    }

    public function test_a_new_group_named_like_a_client_gets_that_client_suggested(): void
    {
        $this->fakeProviders();
        Company::create(['workspace_id' => $this->bot->workspace_id, 'name' => 'Korzin']);
        $client = Company::create(['workspace_id' => $this->bot->workspace_id, 'name' => 'Korzinka']);
        $this->postUpdate($this->bot, $this->telegramUpdate('Salom', 1, ['chat' => ['id' => -501, 'type' => 'group', 'title' => 'KORZINKA Sergeli']]));
        $this->postUpdate($this->bot, $this->telegramUpdate('Salom', 2, ['chat' => ['id' => -700, 'type' => 'group', 'title' => 'Havas']]));
        $group = Conversation::where('external_chat_id', '-501')->sole();
        $other = Conversation::where('external_chat_id', '-700')->sole();

        $this->actingAs($this->member('admin'));

        Livewire::test(ChatIndex::class)
            ->call('edit', $group->id)
            ->assertSet('editCompany', (string) $client->id)
            ->assertSet('editPurpose', 'client')
            ->assertSee('is suggested from the name of the group');

        $this->assertNull($group->fresh()->company_id, 'A suggestion changes nothing until the admin saves.');
        $this->assertSame(ChatPurpose::New, $group->fresh()->purpose);

        Livewire::test(ChatIndex::class)->call('edit', $group->id)->call('save')->assertHasNoErrors();
        $this->assertSame($client->id, $group->fresh()->company_id);

        Livewire::test(ChatIndex::class)->call('edit', $other->id)->assertSet('editCompany', '')->assertSet('editPurpose', 'new')->assertDontSee('is suggested from the name of the group');
    }

    /**
     * The client reports a scale, our employee answers, the client asks for a scanner.
     *
     * @return array{0: Message, 1: Message, 2: Message}
     */
    private function talk(): array
    {
        $this->postUpdate($this->bot, $this->telegramUpdate('Весы не включаются', 1, self::GROUP));
        $this->postUpdate($this->bot, $this->telegramUpdate('Сейчас посмотрю', 2, self::GROUP + ['from' => ['id' => 42]]));
        $this->postUpdate($this->bot, $this->telegramUpdate('И ещё нужен сканер на вторую кассу', 3, self::GROUP));

        return Message::where('conversation_id', $this->chat->id)->orderBy('id')->get()->all();
    }

    private function member(string $role): User
    {
        $user = User::factory()->create();
        $user->workspaces()->attach($this->bot->workspace_id, ['role' => $role]);

        return $user;
    }
}
