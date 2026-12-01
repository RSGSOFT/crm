<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Crm\TicketReporter;
use App\Crm\TicketSorter;
use App\Crm\TicketTracker;
use App\Enums\CaseStatus;
use App\Enums\ChatPurpose;
use App\Enums\ContactKind;
use App\Enums\KnowledgeKind;
use App\Livewire\Panel\Tickets\Show as TicketShow;
use App\Models\Bot;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\ConversationCase;
use App\Models\KnowledgeDocument;
use App\Models\Message;
use App\Models\TicketReport;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Support\FakesBotProviders;
use Tests\TestCase;

/**
 * Part B of the bot in client groups (owner, 2026-12-01): the ticket closes when the client
 * says it is solved, goes to whoever of ours did the most, and the AI writes its own solution
 * when the ticket opens and a report when it closes. Only admins see that for now.
 */
class TicketReportsTest extends TestCase
{
    use FakesBotProviders;
    use RefreshDatabase;

    private const GROUP = ['chat' => ['id' => -500, 'type' => 'group', 'title' => 'Korzinka support']];

    private Bot $bot;

    private Conversation $chat;

    private Contact $first;

    private Contact $busiest;

    protected function setUp(): void
    {
        parent::setUp();

        config(['bots.cases.auto_sort' => true, 'bots.cases.sort_quiet_seconds' => 300, 'bots.reports.enabled' => true, 'bots.reports.show_to_operators' => false]);

        $this->bot = Bot::factory()->withPublishedPrompt()->create(['username' => 'test_bot']);
        $this->first = Contact::factory()->takingTickets()->create(['bot_id' => $this->bot->id, 'external_id' => '42', 'kind' => ContactKind::Staff]);
        $this->busiest = Contact::factory()->takingTickets()->create(['bot_id' => $this->bot->id, 'external_id' => '43', 'kind' => ContactKind::Staff]);
        $client = Company::create(['workspace_id' => $this->bot->workspace_id, 'name' => 'Korzinka', 'auto_tickets' => true]);
        $this->chat = Conversation::factory()->group()->create([
            'bot_id' => $this->bot->id, 'external_chat_id' => '-500', 'title' => 'Korzinka support', 'purpose' => ChatPurpose::Client,
            'company_id' => $client->id,
        ]);
    }

    public function test_the_client_says_it_is_solved_and_the_ticket_closes_for_the_most_active_employee(): void
    {
        $ticket = $this->ticketWithAnswers();
        $this->fakeProviders([$this->claudeToolUse('sort_messages', [
            'tickets' => [['existing_ticket' => $ticket->id, 'kind' => 'problem', 'description' => 'Printer ishladi.', 'messages' => [1]]],
            'solved' => [['ticket' => $ticket->id, 'message' => 1]],
        ])]);

        $this->postUpdate($this->bot, $this->telegramUpdate('Rahmat, ishladi!', 10, self::GROUP));
        $this->travel(6)->minutes();
        $this->assertSame(1, app(TicketSorter::class)->sortWaiting());

        $ticket->refresh();
        $this->assertSame(CaseStatus::Resolved, $ticket->status);
        $this->assertSame(TicketTracker::CLOSED_BY_THANKS, $ticket->closed_reason);
        $this->assertSame('solved', $ticket->client_verdict);
        $this->assertNotNull($ticket->ended_at);
        $this->assertSame($this->busiest->id, $ticket->assigned_contact_id, 'The one who wrote most owns it, not the first to answer.');

        $sent = $this->sent('/sendMessage');
        $this->assertCount(1, $sent);
        $this->assertStringContainsString('«Printer chek chiqarmayapti» завершено. Открыто', $sent[0]['text']);
        $this->assertSame('ticket:'.$ticket->id.':reopen', $sent[0]['reply_markup']['inline_keyboard'][0][0]['callback_data']);

        // Only the client can say it is not solved after all.
        $this->postUpdate($this->bot, $this->press($ticket, 43, 20));
        $this->assertSame(CaseStatus::Resolved, $ticket->fresh()->status);

        $this->postUpdate($this->bot, $this->press($ticket, 777, 21));
        $ticket->refresh();
        $this->assertSame(CaseStatus::Open, $ticket->status);
        $this->assertNull($ticket->ended_at);
        $this->assertSame('not_solved', $ticket->client_verdict);
    }

    public function test_thanks_before_any_of_ours_answered_closes_nothing(): void
    {
        $ticket = ConversationCase::create([
            'workspace_id' => $this->bot->workspace_id, 'bot_id' => $this->bot->id, 'conversation_id' => $this->chat->id,
            'status' => 'open', 'topic' => 'Kassa', 'started_at' => now(), 'last_message_at' => now(),
        ]);
        $this->fakeProviders([$this->claudeToolUse('sort_messages', [
            'tickets' => [['existing_ticket' => $ticket->id, 'kind' => 'problem', 'description' => 'Kassa.', 'messages' => [1]]],
            'solved' => [['ticket' => $ticket->id, 'message' => 1]],
        ])]);

        $this->postUpdate($this->bot, $this->telegramUpdate('Rahmat', 10, self::GROUP));
        $this->travel(6)->minutes();
        app(TicketSorter::class)->sortWaiting();

        $this->assertTrue($ticket->fresh()->isOpen());
        $this->assertSame([], $this->sent('/sendMessage'));
    }

    public function test_the_ai_writes_its_solution_when_the_ticket_opens_and_the_report_when_it_closes(): void
    {
        KnowledgeDocument::create([
            'workspace_id' => $this->bot->workspace_id, 'bot_id' => $this->bot->id, 'title' => 'Printer', 'content' => 'Printer chek chiqarmasa, lentani tekshiring.',
            'source_type' => 'text',
        ]);
        $ticket = $this->ticketWithAnswers();
        $this->fakeProviders([
            $this->claudeToolUse('record_solution', ['solution' => 'Lentani tekshiring va printerni qayta yoqing.', 'used_knowledge' => false, 'confidence' => 'medium']),
            $this->claudeToolUse('record_ticket_report', [
                'verdict' => 'partly', 'how_solved' => 'Xodim lentani almashtirdi.', 'missing_knowledge' => 'Lenta almashtirish tartibi.',
                'knowledge_draft' => 'Printer chek chiqarmasa: lentani almashtiring.',
            ]),
        ]);

        $this->assertSame(1, app(TicketReporter::class)->writeDue());

        $request = $this->claudeRequests()[0];
        $this->assertSame(config('bots.reports.model'), $request['model']);
        $this->assertStringContainsString('Printer chek chiqarmayapti', $request['messages'][0]['content']);
        $this->assertStringNotContainsString('Lentani almashtiramiz', $request['messages'][0]['content'], 'Our answer is hidden: the AI solves it on its own.');

        $report = TicketReport::sole();
        $this->assertSame('Lentani tekshiring va printerni qayta yoqing.', $report->solution);
        $this->assertNull($report->report_at);
        $this->assertSame(0, app(TicketReporter::class)->writeDue(), 'No report while the ticket is open.');

        app(TicketTracker::class)->close($ticket);
        $this->assertSame(1, app(TicketReporter::class)->writeDue());

        $report->refresh();
        $this->assertSame(TicketReport::PARTLY, $report->verdict);
        $this->assertSame('Lenta almashtirish tartibi.', $report->missing_knowledge);
        $this->assertStringContainsString('<ai_solution>', $this->claudeRequests()[1]['messages'][0]['content']);
        $this->assertSame(0, app(TicketReporter::class)->writeDue(), 'Each is written once.');

        // An operator sees neither the solution nor the report for now.
        $operator = User::factory()->create();
        $operator->workspaces()->attach($this->bot->workspace_id, ['role' => 'operator']);
        $this->actingAs($operator);
        Livewire::test(TicketShow::class, ['ticket' => $ticket->uuid])->assertDontSee('AI solution and report')->assertDontSee('Xodim lentani almashtirdi.');
        $this->get(route('panel.ticket-reports.index'))->assertForbidden();

        // An admin sees both and turns the draft into a knowledge document.
        $admin = User::factory()->create();
        $admin->workspaces()->attach($this->bot->workspace_id, ['role' => 'admin']);
        $this->actingAs($admin);
        Livewire::test(TicketShow::class, ['ticket' => $ticket->uuid])
            ->assertSee('Xodim lentani almashtirdi.')
            ->call('addToKnowledge')
            ->assertSee('Added to knowledge as a draft');

        $document = KnowledgeDocument::where('kind', KnowledgeKind::Solution)->sole();
        $this->assertSame('Printer chek chiqarmasa: lentani almashtiring.', $document->content);
        $this->assertSame($document->id, $report->fresh()->knowledge_document_id);

        $this->get(route('panel.ticket-reports.index'))->assertOk()->assertSee('AI was partly right')->assertSee('Lenta almashtirish tartibi.');
    }

    public function test_a_failing_model_is_tried_a_few_times_and_old_tickets_are_left_alone(): void
    {
        $this->ticketWithAnswers();
        $old = ConversationCase::create([
            'workspace_id' => $this->bot->workspace_id, 'bot_id' => $this->bot->id, 'conversation_id' => $this->chat->id,
            'status' => 'open', 'topic' => 'Old', 'started_at' => now()->subDays(5), 'last_message_at' => now(),
        ]);
        $this->fakeProviders([$this->claudeText('No tool.'), $this->claudeText('No tool.'), $this->claudeText('No tool.'), $this->claudeText('No tool.')]);

        foreach (range(1, 4) as $run) {
            $this->assertSame(0, app(TicketReporter::class)->writeDue());
        }

        $this->assertCount(3, $this->claudeRequests(), 'Three tries, then the ticket is left.');
        $this->assertSame(3, TicketReport::sole()->attempts);
        $this->assertNotNull(TicketReport::sole()->error);
        $this->assertNull($old->report()->first());
    }

    /**
     * An open ticket: the client wrote, the first employee answered once, the second twice.
     */
    private function ticketWithAnswers(): ConversationCase
    {
        $ticket = ConversationCase::create([
            'workspace_id' => $this->bot->workspace_id, 'bot_id' => $this->bot->id, 'conversation_id' => $this->chat->id,
            'status' => 'open', 'kind' => 'problem', 'topic' => 'Printer chek chiqarmayapti', 'summary' => 'Printer chek chiqarmayapti.',
            'started_at' => now(), 'last_message_at' => now(), 'first_reply_at' => now(), 'first_staff_reply_at' => now(),
            'assigned_contact_id' => $this->first->id,
            'opened_by_contact_id' => Contact::factory()->create(['bot_id' => $this->bot->id, 'external_id' => '777', 'language_code' => 'ru'])->id,
        ]);

        foreach ([[null, 'Printer chek chiqarmayapti'], [$this->first, 'Hozir qarayman'], [$this->busiest, 'Lentani almashtiramiz'], [$this->busiest, 'Tayyor']] as $i => [$author, $text]) {
            Message::create([
                'workspace_id' => $this->bot->workspace_id, 'bot_id' => $this->bot->id, 'conversation_id' => $this->chat->id, 'case_id' => $ticket->id,
                'contact_id' => $author?->id ?? $ticket->opened_by_contact_id, 'role' => 'user', 'content' => Message::textContent($text),
                'external_message_id' => (string) (100 + $i), 'status' => 'skipped',
            ]);
        }

        return $ticket;
    }

    /**
     * @return array<string, mixed>
     */
    private function press(ConversationCase $ticket, int $from, int $updateId): array
    {
        return [
            'update_id' => $updateId,
            'callback_query' => [
                'id' => 'cb-'.$updateId,
                'from' => ['id' => $from, 'is_bot' => false, 'first_name' => 'Someone', 'language_code' => 'ru'],
                'message' => ['message_id' => 9001, 'chat' => ['id' => -500, 'type' => 'group']],
                'data' => 'ticket:'.$ticket->id.':reopen',
            ],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function sent(string $method): array
    {
        return Http::recorded(fn (Request $request): bool => str_contains($request->url(), $method))
            ->map(fn (array $pair): array => $pair[0]->data())->values()->all();
    }
}
