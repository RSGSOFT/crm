<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Crm\TicketPresenter;
use App\Crm\TicketTracker;
use App\Crm\WorkingHours;
use App\Enums\ChatPurpose;
use App\Enums\ContactKind;
use App\Models\Bot;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\ConversationCase;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakesBotProviders;
use Tests\TestCase;

/**
 * A ticket is counted from a working day and hour, and answer times are measured in working time.
 * The working week in these tests: Monday to Saturday, 09:00 to 18:00, Tashkent.
 */
class WorkingHoursTest extends TestCase
{
    use FakesBotProviders;
    use RefreshDatabase;

    private const GROUP = ['chat' => ['id' => -500, 'type' => 'group', 'title' => 'Korzinka support']];

    protected function setUp(): void
    {
        parent::setUp();

        config(['bots.timezone' => 'Asia/Tashkent', 'bots.work' => ['days' => [1, 2, 3, 4, 5, 6], 'from' => '09:00', 'to' => '18:00']]);
    }

    public function test_the_next_working_hour_and_working_minutes_are_counted_in_tashkent_time(): void
    {
        $at = fn (string $local): CarbonImmutable => CarbonImmutable::parse($local, 'Asia/Tashkent');
        $next = fn (string $local): string => WorkingHours::next($at($local))->setTimezone('Asia/Tashkent')->format('Y-m-d H:i');

        // 2026-11-27 is a Friday, 28 a Saturday, 29 a Sunday, 30 a Monday.
        $this->assertSame('2026-11-27 10:15', $next('2026-11-27 10:15'), 'During the day: the moment itself.');
        $this->assertSame('2026-11-27 09:00', $next('2026-11-27 07:30'), 'Early morning: the same day at opening.');
        $this->assertSame('2026-11-28 09:00', $next('2026-11-27 18:00'), 'At closing time: the next working day.');
        $this->assertSame('2026-11-28 09:00', $next('2026-11-27 23:10'));
        $this->assertSame('2026-11-30 09:00', $next('2026-11-28 19:00'), 'Saturday evening: Monday, Sunday is a day off.');
        $this->assertSame('2026-11-30 09:00', $next('2026-11-29 12:00'));

        $this->assertTrue(WorkingHours::isOpen($at('2026-11-28 17:59')));
        $this->assertFalse(WorkingHours::isOpen($at('2026-11-29 12:00')));

        $minutes = fn (string $from, string $to): int => WorkingHours::minutesBetween($at($from), $at($to));
        $this->assertSame(20, $minutes('2026-11-27 10:00', '2026-11-27 10:20'));
        $this->assertSame(10, $minutes('2026-11-27 23:00', '2026-11-28 09:10'), 'The night is not counted.');
        $this->assertSame(30, $minutes('2026-11-28 17:45', '2026-11-30 09:15'), 'Nor is Sunday.');
        $this->assertSame(0, $minutes('2026-11-29 10:00', '2026-11-29 16:00'));
        $this->assertSame(540, $minutes('2026-11-27 00:00', '2026-11-27 23:59'), 'A whole working day is nine hours.');
        $this->assertSame(0, $minutes('2026-11-27 12:00', '2026-11-27 11:00'));

        $this->assertSame('10 min', TicketPresenter::workSpan($at('2026-11-27 23:00'), $at('2026-11-28 09:10')));
    }

    public function test_a_ticket_that_comes_at_night_is_counted_from_the_next_working_hour(): void
    {
        $bot = Bot::factory()->withPublishedPrompt()->create(['username' => 'test_bot']);
        Contact::factory()->create(['bot_id' => $bot->id, 'external_id' => '42', 'kind' => ContactKind::Staff]);
        Conversation::factory()->group()->create(['bot_id' => $bot->id, 'external_chat_id' => '-500', 'purpose' => ChatPurpose::Client]);
        $this->fakeProviders();

        // Saturday 21:00 in Tashkent.
        $this->travelTo(CarbonImmutable::parse('2026-11-28 21:00', 'Asia/Tashkent'));
        $this->postUpdate($bot, $this->telegramUpdate('Касса зависла', 1, self::GROUP));

        $ticket = ConversationCase::sole();
        $this->assertTrue($ticket->startedOutsideWorkingHours());
        $this->assertSame('2026-11-30 09:00', $ticket->work_started_at->setTimezone('Asia/Tashkent')->format('Y-m-d H:i'));

        // Our employee answers on Monday at 09:12: twelve working minutes, not a day and a half.
        $this->travelTo(CarbonImmutable::parse('2026-11-30 09:12', 'Asia/Tashkent'));
        $this->postUpdate($bot, $this->telegramUpdate('Сейчас посмотрю', 2, self::GROUP + ['from' => ['id' => 42]]));

        $ticket->refresh();
        $this->assertSame('12 min', TicketPresenter::workSpan($ticket->started_at, $ticket->first_staff_reply_at));

        $operator = User::factory()->create();
        $operator->workspaces()->attach($bot->workspace_id, ['role' => 'operator']);
        $this->actingAs($operator)->get('/panel/tickets/'.$ticket->uuid)
            ->assertOk()
            ->assertSee('Counted from')
            ->assertSee('2026-11-30 09:00')
            ->assertSee('12 min');

        // A ticket that comes during the day is counted from its own start.
        $this->travelTo(CarbonImmutable::parse('2026-11-30 11:00', 'Asia/Tashkent'));
        app(TicketTracker::class)->close($ticket);
        $this->postUpdate($bot, $this->telegramUpdate('Сканер не читает', 3, self::GROUP));

        $day = ConversationCase::orderByDesc('id')->first();
        $this->assertFalse($day->startedOutsideWorkingHours());
        $this->assertTrue($day->work_started_at->equalTo($day->started_at));
    }

    public function test_the_chat_is_told_the_exact_day_and_hour_when_a_ticket_is_made_outside_working_hours(): void
    {
        $bot = Bot::factory()->withPublishedPrompt()->create(['username' => 'test_bot']);
        Contact::factory()->create(['bot_id' => $bot->id, 'external_id' => '42', 'kind' => ContactKind::Staff]);
        Conversation::factory()->group()->create(['bot_id' => $bot->id, 'external_chat_id' => '-500', 'purpose' => ChatPurpose::Client]);
        $this->fakeProviders([$this->claudeToolUse('propose_tickets', ['tickets' => [['title' => 'Kassa qotdi', 'description' => 'Kassa qotdi.', 'messages' => [1]]]])]);
        config(['bots.cases.auto_sort' => true]);

        $this->travelTo(CarbonImmutable::parse('2026-11-28 21:00', 'Asia/Tashkent'));
        $this->postUpdate($bot, $this->telegramUpdate('Касса зависла', 1, self::GROUP));
        $this->postUpdate($bot, $this->telegramUpdate('/newticket', 2, self::GROUP + ['from' => ['id' => 42]]));

        $told = $this->telegramTexts()[0];
        $this->assertStringContainsString('«Kassa qotdi»', $told);
        $this->assertStringContainsString('30.11.2026', $told);
        $this->assertStringContainsString('09:00', $told);
    }
}
