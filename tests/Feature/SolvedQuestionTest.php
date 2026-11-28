<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Crm\SolvedQuestion;
use App\Crm\TicketTracker;
use App\Enums\CaseStatus;
use App\Enums\ChatPurpose;
use App\Enums\ContactKind;
use App\Models\Bot;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\ConversationCase;
use App\Models\Message;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakesBotProviders;
use Tests\TestCase;

class SolvedQuestionTest extends TestCase
{
    use FakesBotProviders;
    use RefreshDatabase;

    private const GROUP = ['chat' => ['id' => -500, 'type' => 'group', 'title' => 'Korzinka support']];

    private Bot $bot;

    protected function setUp(): void
    {
        parent::setUp();

        // Open around the clock here, so the tests do not depend on the hour they run at; one test sets real hours.
        config(['bots.cases.ask_solved_after_minutes' => 30, 'app.locale' => 'uz', 'bots.work' => ['days' => [1, 2, 3, 4, 5, 6, 7], 'from' => '00:00', 'to' => '23:59']]);
        $this->bot = Bot::factory()->withPublishedPrompt()->create(['username' => 'test_bot', 'handoff_chat_id' => '-900']);
        Contact::factory()->create(['bot_id' => $this->bot->id, 'external_id' => '42', 'kind' => ContactKind::Staff]);
        $this->clientGroup();
        $this->clientGroup(-600, 'Makro');
        $this->fakeProviders();
    }

    public function test_the_bot_asks_once_after_an_answer_and_a_pause_in_the_language_of_the_client(): void
    {
        $ticket = $this->answeredTicket();

        $this->assertSame(0, app(SolvedQuestion::class)->askWhereQuiet(), 'Too early: the answer was just given.');

        $ticket->update(['last_message_at' => now()->subMinutes(31)]);

        $this->assertSame(1, app(SolvedQuestion::class)->askWhereQuiet());
        $this->assertSame(0, app(SolvedQuestion::class)->askWhereQuiet(), 'Asked only once per ticket.');

        $this->assertSame(['Ваш вопрос решён? «Сканер не читает код»'], $this->telegramTexts());
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/sendMessage')
            && $request['chat_id'] === '-500'
            && $request['reply_markup']['inline_keyboard'][0] === [
                ['text' => 'Да, решён', 'callback_data' => 'ticket:'.$ticket->id.':yes'],
                ['text' => 'Нет, ещё нет', 'callback_data' => 'ticket:'.$ticket->id.':no'],
            ]);

        $this->assertNotNull($ticket->fresh()->solved_asked_at);
        $this->assertSame($ticket->id, Message::where('role', 'assistant')->sole()->case_id);
    }

    public function test_the_bot_does_not_ask_while_the_client_is_still_waiting_or_nobody_answered(): void
    {
        $this->postUpdate($this->bot, $this->telegramUpdate('Никто не отвечает', 1, self::GROUP));
        $unanswered = ConversationCase::sole();
        $unanswered->update(['last_message_at' => now()->subHour()]);

        $this->assertSame(0, app(SolvedQuestion::class)->askWhereQuiet());

        $ticket = $this->answeredTicket(chatId: -600);
        $this->postUpdate($this->bot, $this->telegramUpdate('Не помогло', 13, ['chat' => ['id' => -600, 'type' => 'group', 'title' => 'Makro']]));
        $ticket->update(['last_message_at' => now()->subHour()]);

        $this->assertSame(0, app(SolvedQuestion::class)->askWhereQuiet());
        $this->assertSame([], $this->telegramTexts());
    }

    public function test_yes_from_the_client_closes_the_ticket(): void
    {
        $ticket = $this->answeredTicket();

        $this->postUpdate($this->bot, $this->press($ticket, 'yes'))->assertNoContent();

        $ticket->refresh();
        $this->assertSame(CaseStatus::Resolved, $ticket->status);
        $this->assertSame(SolvedQuestion::SOLVED, $ticket->client_verdict);
        $this->assertSame(SolvedQuestion::CLOSED_BY_CLIENT, $ticket->closed_reason);

        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/answerCallbackQuery') && $request['callback_query_id'] === 'cb-1');
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/editMessageText')
            && $request['message_id'] === 9001
            && $request['text'] === 'Спасибо! Вопрос «Сканер не читает код» отмечен как решённый.');
    }

    public function test_no_keeps_the_ticket_open_and_tells_the_operators(): void
    {
        $ticket = $this->answeredTicket();

        $this->postUpdate($this->bot, $this->press($ticket, 'no'));

        $ticket->refresh();
        $this->assertSame(CaseStatus::Open, $ticket->status);
        $this->assertSame(SolvedQuestion::NOT_SOLVED, $ticket->client_verdict);
        $this->assertSame(["Mijoz savol hal bo'lmaganini aytdi: №{$ticket->id} «Сканер не читает код», chat «Korzinka support»."], $this->telegramTexts());
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/sendMessage') && $request['chat_id'] === '-900');
    }

    public function test_our_employee_cannot_answer_for_the_client_and_a_repeat_or_a_foreign_chat_changes_nothing(): void
    {
        $ticket = $this->answeredTicket();

        $this->postUpdate($this->bot, $this->press($ticket, 'yes', from: 42, updateId: 30));
        $this->assertSame(CaseStatus::Open, $ticket->fresh()->status);

        $this->postUpdate($this->bot, $this->press($ticket, 'yes', updateId: 31, chatId: -777));
        $this->assertSame(CaseStatus::Open, $ticket->fresh()->status, 'A button pressed in another chat is ignored.');

        $this->postUpdate($this->bot, $this->press($ticket, 'yes', updateId: 32));
        $this->postUpdate($this->bot, $this->press($ticket, 'yes', updateId: 32));
        $this->assertSame(CaseStatus::Resolved, $ticket->fresh()->status);

        $this->postUpdate($this->bot, $this->press($ticket, 'no', updateId: 33));
        $this->assertSame(SolvedQuestion::SOLVED, $ticket->fresh()->client_verdict, 'A closed ticket keeps its verdict.');

        $this->postUpdate($this->bot, $this->press($ticket, 'yes', updateId: 34), 'wrong-secret')->assertForbidden();
    }

    public function test_nobody_is_asked_outside_working_days_and_hours(): void
    {
        config(['bots.timezone' => 'Asia/Tashkent', 'bots.work' => ['days' => [1, 2, 3, 4, 5, 6], 'from' => '09:00', 'to' => '18:00']]);

        // Saturday 16:00: answered, then quiet.
        $this->travelTo(CarbonImmutable::parse('2026-11-28 16:00', 'Asia/Tashkent'));
        $this->answeredTicket();

        // Saturday 21:00 and Sunday noon: the pause is long over, but it is not working time.
        $this->travelTo(CarbonImmutable::parse('2026-11-28 21:00', 'Asia/Tashkent'));
        $this->assertSame(0, app(SolvedQuestion::class)->askWhereQuiet());
        $this->travelTo(CarbonImmutable::parse('2026-11-29 12:00', 'Asia/Tashkent'));
        $this->assertSame(0, app(SolvedQuestion::class)->askWhereQuiet());

        // Monday 09:05: now the client is asked.
        $this->travelTo(CarbonImmutable::parse('2026-11-30 09:05', 'Asia/Tashkent'));
        $this->assertSame(1, app(SolvedQuestion::class)->askWhereQuiet());
    }

    public function test_the_question_can_be_switched_off(): void
    {
        config(['bots.cases.ask_solved_after_minutes' => 0]);
        $this->answeredTicket()->update(['last_message_at' => now()->subDay()]);

        $this->assertSame(0, app(SolvedQuestion::class)->askWhereQuiet());
    }

    public function test_an_asked_ticket_nobody_pressed_still_closes_after_the_long_silence(): void
    {
        $ticket = $this->answeredTicket();
        $ticket->update(['last_message_at' => now()->subMinutes(31)]);
        app(SolvedQuestion::class)->askWhereQuiet();
        $ticket->update(['last_message_at' => now()->subHours(25)]);

        app(TicketTracker::class)->closeSilent();

        $this->assertSame(CaseStatus::Resolved, $ticket->fresh()->status);
        $this->assertNull($ticket->fresh()->client_verdict);
    }

    /**
     * A ticket a client opened in a group and our employee answered.
     */
    private function answeredTicket(int $chatId = -500): ConversationCase
    {
        $group = ['chat' => ['id' => $chatId, 'type' => 'group', 'title' => $chatId === -500 ? 'Korzinka support' : 'Makro']];

        $this->postUpdate($this->bot, $this->telegramUpdate('Сканер не читает код', abs($chatId) + 1, $group));
        $this->postUpdate($this->bot, $this->telegramUpdate('Протрите стекло', abs($chatId) + 2, $group + ['from' => ['id' => 42]]));

        return ConversationCase::orderByDesc('id')->firstOrFail();
    }

    /**
     * @return array<string, mixed>
     */
    private function press(ConversationCase $ticket, string $choice, int $from = 777, int $updateId = 20, int $chatId = -500): array
    {
        return [
            'update_id' => $updateId,
            'callback_query' => [
                'id' => 'cb-1',
                'from' => ['id' => $from, 'is_bot' => false, 'first_name' => 'Aziz', 'language_code' => 'ru'],
                'message' => ['message_id' => 9001, 'chat' => ['id' => $chatId, 'type' => 'group']],
                'data' => 'ticket:'.$ticket->id.':'.$choice,
            ],
        ];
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
