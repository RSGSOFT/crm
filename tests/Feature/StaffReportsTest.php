<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Crm\StaffReports;
use App\Enums\ChatPurpose;
use App\Enums\ContactKind;
use App\Enums\MessageStatus;
use App\Livewire\Panel\Tickets\Show as TicketShow;
use App\Models\Bot;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\ConversationCase;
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
 * Part C of the bot in client groups (owner, 2026-12-01): a ticket solved outside the chat (a call,
 * AnyDesk, a visit). The bot asks the ticket's owner in private Telegram, reminds them, and writes
 * the report from the answer; an employee who never opened the bot is reported to the admin.
 */
class StaffReportsTest extends TestCase
{
    use FakesBotProviders;
    use RefreshDatabase;

    private Bot $bot;

    private Contact $owner;

    private ConversationCase $ticket;

    private TicketReport $report;

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'bots.reports.enabled' => true,
            'bots.reports.staff.enabled' => true,
            'bots.admin.telegram_chat_id' => '-900',
        ]);

        $this->bot = Bot::factory()->withPublishedPrompt()->create(['username' => 'rsg_bot']);
        $this->owner = Contact::factory()->takingTickets()->create([
            'bot_id' => $this->bot->id, 'external_id' => '42', 'kind' => ContactKind::Staff, 'first_name' => 'Bobur', 'last_name' => '', 'language_code' => 'en',
        ]);
        $group = Conversation::factory()->group()->create([
            'bot_id' => $this->bot->id, 'external_chat_id' => '-500', 'purpose' => ChatPurpose::Client,
        ]);
        $this->ticket = ConversationCase::create([
            'workspace_id' => $this->bot->workspace_id, 'bot_id' => $this->bot->id, 'conversation_id' => $group->id,
            'status' => 'resolved', 'kind' => 'problem', 'topic' => 'Kassa ishlamayapti', 'summary' => 'Kassa dasturi ochilmayapti.',
            'started_at' => now()->subHour(), 'ended_at' => now(), 'last_message_at' => now(),
            'first_reply_at' => now(), 'first_staff_reply_at' => now(), 'assigned_contact_id' => $this->owner->id,
        ]);
        $this->report = TicketReport::create([
            'workspace_id' => $this->bot->workspace_id, 'case_id' => $this->ticket->id,
            'solution' => 'Dasturni qayta o\'rnating.', 'solution_at' => now(),
            'verdict' => TicketReport::NOT_IN_CHAT, 'how_solved' => 'Chatda ko\'rinmaydi.', 'report_at' => now(),
        ]);
    }

    public function test_an_employee_who_never_opened_the_bot_is_reported_to_the_admin_once_and_asked_after_connecting(): void
    {
        $this->fakeProviders();

        app(StaffReports::class)->run();
        app(StaffReports::class)->run();

        $this->report->refresh();
        $this->assertSame(TicketReport::STAFF_NOT_CONNECTED, $this->report->staff_status);
        $this->assertNotNull($this->report->admin_asked_at);

        $sent = $this->sent();
        $this->assertCount(1, $sent, 'The admin is asked once a day, not every minute.');
        $this->assertSame('-900', (string) $sent[0]['chat_id']);
        $this->assertStringContainsString('https://t.me/rsg_bot', $sent[0]['text']);
        $this->assertStringContainsString('#'.$this->ticket->id, $sent[0]['text']);

        // The employee opens the bot: the question goes on the next run.
        $this->privateChat();
        app(StaffReports::class)->run();

        $this->report->refresh();
        $this->assertSame(TicketReport::STAFF_ASKED, $this->report->staff_status);
        $question = $this->sent()[1];
        $this->assertSame('42', (string) $question['chat_id']);
        $this->assertStringContainsString('Kassa ishlamayapti', $question['text']);
        $this->assertSame([], $this->claudeRequests());
    }

    public function test_the_answer_is_not_answered_by_the_model_and_becomes_the_report(): void
    {
        $this->privateChat();
        $this->fakeProviders([$this->claudeToolUse('record_employee_report', [
            'enough' => true, 'verdict' => 'different', 'how_solved' => 'AnyDesk orqali kassa dasturi yangilandi.',
            'knowledge_draft' => 'Kassa dasturi ochilmasa: yangi versiyani o\'rnating.',
        ])]);

        app(StaffReports::class)->run();
        $this->postUpdate($this->bot, $this->telegramUpdate('AnyDesk orqali ulanib dasturni yangiladim', 10, ['from' => ['id' => 42], 'chat' => ['id' => 42]]));

        $answer = Message::where('role', 'user')->sole();
        $this->assertSame(MessageStatus::Skipped, $answer->status, 'The model does not chat back.');

        $this->assertSame(0, app(StaffReports::class)->run(), 'Waits while the employee may still be writing.');
        $this->assertSame([], $this->claudeRequests());

        $this->travel(3)->minutes();
        $this->assertSame(1, app(StaffReports::class)->run());

        $this->report->refresh();
        $this->assertSame(TicketReport::STAFF_DONE, $this->report->staff_status);
        $this->assertSame(TicketReport::DIFFERENT, $this->report->verdict);
        $this->assertSame('AnyDesk orqali kassa dasturi yangilandi.', $this->report->how_solved);
        $this->assertStringContainsString('dasturni yangiladim', (string) $this->report->staff_answer);
        $this->assertStringContainsString('<employee_answer>', $this->claudeRequests()[0]['messages'][0]['content']);
        // Telegram said the employee writes in Russian, so the thanks is in Russian.
        $this->assertStringContainsString('Спасибо! Отчёт по обращению #'.$this->ticket->id, last($this->sent())['text']);

        // Afterwards the employee talks to the bot as usual.
        $this->assertFalse(app(StaffReports::class)->claims(Message::where('role', 'user')->sole()));

        // The admin sees the employee's words on the ticket page.
        $admin = User::factory()->create();
        $admin->workspaces()->attach($this->bot->workspace_id, ['role' => 'admin']);
        $this->actingAs($admin);
        Livewire::test(TicketShow::class, ['ticket' => $this->ticket->uuid])
            ->assertSee('The employee told how it was solved')
            ->assertSee('dasturni yangiladim');
    }

    public function test_a_thin_answer_gets_one_more_question(): void
    {
        $this->privateChat();
        $this->fakeProviders([
            $this->claudeToolUse('record_employee_report', ['enough' => false, 'follow_up' => 'What exactly did you do?', 'how_solved' => '']),
            $this->claudeToolUse('record_employee_report', ['enough' => true, 'verdict' => 'matched', 'how_solved' => 'Dastur qayta o\'rnatildi.']),
        ]);

        app(StaffReports::class)->run();
        $this->postUpdate($this->bot, $this->telegramUpdate('Done', 10, ['from' => ['id' => 42], 'chat' => ['id' => 42]]));
        $this->travel(3)->minutes();
        app(StaffReports::class)->run();

        $this->report->refresh();
        $this->assertSame(TicketReport::STAFF_ASKED, $this->report->staff_status);
        $this->assertSame(1, $this->report->staff_follow_ups);
        $this->assertSame('What exactly did you do?', last($this->sent())['text']);

        $this->postUpdate($this->bot, $this->telegramUpdate('Reinstalled the program', 11, ['from' => ['id' => 42], 'chat' => ['id' => 42]]));
        $this->travel(3)->minutes();
        app(StaffReports::class)->run();

        $this->report->refresh();
        $this->assertSame(TicketReport::STAFF_DONE, $this->report->staff_status);
        $this->assertSame(TicketReport::MATCHED, $this->report->verdict);
        $this->assertStringContainsString('Done', (string) $this->report->staff_answer);
        $this->assertStringContainsString('Reinstalled the program', (string) $this->report->staff_answer);
        $this->assertStringContainsString('Employee: Done', $this->claudeRequests()[1]['messages'][0]['content']);
    }

    public function test_silence_gets_reminders_then_the_bot_stops(): void
    {
        $this->privateChat();
        $this->fakeProviders();

        app(StaffReports::class)->run();

        foreach (range(1, 3) as $reminder) {
            $this->travel(121)->minutes();
            app(StaffReports::class)->run();
        }

        $texts = array_column($this->sent(), 'text');
        $this->assertCount(4, $texts);
        $this->assertStringContainsString('Reminder', $texts[3]);

        $this->travel(121)->minutes();
        app(StaffReports::class)->run();

        $this->assertSame(TicketReport::STAFF_NO_ANSWER, $this->report->fresh()->staff_status);
        $this->assertCount(4, $this->sent());
    }

    public function test_a_ticket_without_an_owner_and_a_ticket_seen_in_the_chat_are_not_asked_about(): void
    {
        $this->privateChat();
        $this->fakeProviders();
        $this->ticket->update(['assigned_contact_id' => null]);

        app(StaffReports::class)->run();
        $this->assertSame(TicketReport::STAFF_SKIPPED, $this->report->fresh()->staff_status);

        $this->report->update(['staff_status' => null, 'verdict' => TicketReport::MATCHED]);
        $this->ticket->update(['assigned_contact_id' => $this->owner->id]);
        app(StaffReports::class)->run();

        $this->assertNull($this->report->fresh()->staff_status);
        $this->assertSame([], $this->sent());
    }

    private function privateChat(): Conversation
    {
        return Conversation::factory()->create([
            'bot_id' => $this->bot->id, 'external_chat_id' => '42', 'contact_id' => $this->owner->id,
        ]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function sent(): array
    {
        return Http::recorded(fn (Request $request): bool => str_contains($request->url(), '/sendMessage'))
            ->map(fn (array $pair): array => $pair[0]->data())->values()->all();
    }
}
