<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Crm\TaskBoard;
use App\Crm\TaskFinder;
use App\Enums\ChatPurpose;
use App\Enums\ContactKind;
use App\Models\Bot;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Position;
use App\Models\Task;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakesBotProviders;
use Tests\TestCase;

class AccountingTasksTest extends TestCase
{
    use FakesBotProviders;
    use RefreshDatabase;

    private const int GROUP = -800;

    private const int BOB = 501;

    private const int ACCOUNTANT = 502;

    private Bot $bot;

    private Conversation $group;

    protected function setUp(): void
    {
        parent::setUp();

        // A Monday morning in the accountant's working hours.
        $this->travelTo(CarbonImmutable::parse('2026-11-30 10:00', (string) config('bots.timezone')));

        $this->bot = Bot::factory()->withPublishedPrompt()->create(['username' => 'test_bot']);
        $this->group = Conversation::factory()->group()->create([
            'bot_id' => $this->bot->id, 'external_chat_id' => (string) self::GROUP, 'title' => 'RSG accounting', 'purpose' => ChatPurpose::Accounting,
        ]);

        Position::ensureDefaults((int) $this->bot->workspace_id);
        $role = fn (string $name): int => (int) Position::where('workspace_id', $this->bot->workspace_id)->where('name', $name)->value('id');

        Contact::factory()->create(['bot_id' => $this->bot->id, 'external_id' => (string) self::BOB, 'first_name' => 'Bob', 'last_name' => '', 'kind' => ContactKind::Staff, 'position_id' => $role('Operator')]);
        Contact::factory()->create(['bot_id' => $this->bot->id, 'external_id' => (string) self::ACCOUNTANT, 'first_name' => 'Dilnoza', 'last_name' => '', 'username' => 'dilnoza', 'kind' => ContactKind::Staff, 'position_id' => $role('Accountant')]);
    }

    public function test_a_request_in_the_accounting_group_becomes_a_task_with_buttons(): void
    {
        $korzinka = Company::create(['workspace_id' => $this->bot->workspace_id, 'name' => 'Korzinka']);
        $this->fakeProviders([$this->found([['message' => 1, 'kind' => 'agreement', 'title' => 'Договор на обслуживание весов', 'details' => 'На 12 месяцев.', 'client' => 'korzinka']])]);

        $this->say(self::BOB, 'Нужен договор для Korzinka на обслуживание весов, на 12 месяцев', 1);
        $this->say(self::ACCOUNTANT, 'Хорошо', 2);

        // The group is still talking: nothing is read yet.
        $this->assertSame(0, app(TaskFinder::class)->findWaiting());

        $this->travel(1)->minutes();
        $this->assertSame(1, app(TaskFinder::class)->findWaiting());

        $task = Task::sole();
        $this->assertSame('agreement', $task->kind);
        $this->assertSame('Договор на обслуживание весов', $task->title);
        $this->assertSame($korzinka->id, $task->company_id);
        $this->assertSame('Bob', $task->requestedBy->displayName());
        $this->assertTrue($task->isOpen());

        // The model saw who is the accountant, and the group was told under the request, with two buttons.
        $this->assertStringContainsString('from="accountant"', $this->claudeRequests()[0]['messages'][0]['content']);
        $sent = $this->sentMessages();
        $this->assertCount(1, $sent);
        $this->assertStringContainsString('#'.$task->id, (string) $sent[0]['text']);
        $this->assertStringContainsString('Korzinka', (string) $sent[0]['text']);
        $this->assertStringContainsString('task:'.$task->id.':done', json_encode($sent[0]));
        $this->assertStringContainsString('task:'.$task->id.':later', json_encode($sent[0]));

        // Read once: the same messages are not sent to the model again.
        $this->travel(1)->minutes();
        $this->assertSame(0, app(TaskFinder::class)->findWaiting());
        $this->assertCount(1, $this->claudeRequests());
    }

    public function test_what_the_accountant_writes_is_never_a_task_and_other_groups_are_not_read(): void
    {
        $this->fakeProviders([$this->found([['message' => 1, 'kind' => 'invoice', 'title' => 'Счёт-фактура']])]);
        Conversation::factory()->group()->create(['bot_id' => $this->bot->id, 'external_chat_id' => '-900', 'purpose' => ChatPurpose::Operators]);

        // Only the accountant wrote: the model is not asked at all.
        $this->say(self::ACCOUNTANT, 'Отправила счёт-фактуру в Makro', 1);
        $this->say(self::BOB, 'Нужен договор', 2, -900);
        $this->travel(1)->minutes();

        $this->assertSame(0, app(TaskFinder::class)->findWaiting());
        $this->assertSame([], $this->claudeRequests());

        // With a colleague's message next to it the model is asked, but its pick of the accountant's message is refused.
        $this->say(self::ACCOUNTANT, 'Отправила ещё одну счёт-фактуру', 3);
        $this->say(self::BOB, 'Спасибо', 4);
        $this->travel(1)->minutes();

        $this->assertSame(0, app(TaskFinder::class)->findWaiting());
        $this->assertCount(1, $this->claudeRequests());
        $this->assertSame(0, Task::count());
    }

    public function test_only_the_accountant_may_answer_done_or_not_yet(): void
    {
        $this->fakeProviders();
        $task = $this->task();

        $this->postUpdate($this->bot, $this->press($task, 'done', self::BOB))->assertNoContent();
        $this->assertTrue($task->refresh()->isOpen());
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/answerCallbackQuery') && $request['text'] === 'Only the accountant can answer this.');

        $this->postUpdate($this->bot, $this->press($task, 'later', self::ACCOUNTANT, 21))->assertNoContent();
        $this->assertTrue($task->refresh()->isOpen());
        $this->assertNotNull($task->not_yet_at);

        $this->postUpdate($this->bot, $this->press($task, 'done', self::ACCOUNTANT, 22))->assertNoContent();
        $task->refresh();
        $this->assertSame(Task::DONE, $task->status);
        $this->assertSame('Dilnoza', $task->doneBy->displayName());
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/editMessageText') && str_contains((string) $request['text'], 'Dilnoza'));

        // A task from another chat cannot be closed from here.
        $other = $this->task();
        $this->postUpdate($this->bot, $this->press($other, 'done', self::ACCOUNTANT, 23, -900))->assertNoContent();
        $this->assertTrue($other->refresh()->isOpen());
    }

    public function test_open_tasks_are_repeated_every_half_hour_in_the_accountants_working_hours_only(): void
    {
        $this->fakeProviders();
        $first = $this->task('Договор для Korzinka');
        $second = $this->task('Счёт-фактура для Makro');
        $board = app(TaskBoard::class);

        // Just told to the group: not repeated at once.
        $this->assertSame(0, $board->remindDue());

        $this->travel(31)->minutes();
        $this->assertSame(1, $board->remindDue());
        $this->assertSame(0, $board->remindDue());

        $reminder = $this->sentMessages()[0];
        $this->assertStringContainsString('@dilnoza', (string) $reminder['text']);
        $this->assertStringContainsString('#'.$first->id, (string) $reminder['text']);
        $this->assertStringContainsString('#'.$second->id, (string) $reminder['text']);
        $this->assertStringContainsString('task:'.$second->id.':done', json_encode($reminder));
        $this->assertSame('9001', $this->group->refresh()->tasks_reminder_message_id);

        // Half an hour later the list comes again and the old one is removed from the group.
        $this->travel(30)->minutes();
        $this->assertSame(1, $board->remindDue());
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/deleteMessage') && (int) $request['message_id'] === 9001);

        // "Done" under the list: the list is sent again without that task.
        $this->postUpdate($this->bot, $this->press($first, 'done', self::ACCOUNTANT))->assertNoContent();
        $this->assertSame(Task::DONE, $first->refresh()->status);
        $last = collect($this->sentMessages())->last();
        $this->assertStringNotContainsString('#'.$first->id.' ', (string) $last['text']);
        $this->assertStringContainsString('#'.$second->id, (string) $last['text']);

        // After 17:00, and on Saturday, nobody is reminded.
        $sent = count($this->sentMessages());
        $this->travelTo(CarbonImmutable::parse('2026-11-30 17:05', (string) config('bots.timezone')));
        $this->assertSame(0, $board->remindDue());
        $this->travelTo(CarbonImmutable::parse('2026-12-05 11:00', (string) config('bots.timezone')));
        $this->assertSame(0, $board->remindDue());
        $this->assertCount($sent, $this->sentMessages());

        // Monday morning it starts again.
        $this->travelTo(CarbonImmutable::parse('2026-12-07 09:01', (string) config('bots.timezone')));
        $this->assertSame(1, $board->remindDue());
    }

    public function test_the_panel_lists_the_tasks_for_everyone_but_an_operator(): void
    {
        $this->task('Договор для Korzinka');

        $admin = User::factory()->create();
        $admin->workspaces()->attach($this->bot->workspace_id, ['role' => 'admin']);
        $operator = User::factory()->create();
        $operator->workspaces()->attach($this->bot->workspace_id, ['role' => 'operator']);

        $this->actingAs($admin)->get('/panel/tasks')->assertOk()->assertSee('Договор для Korzinka')->assertSee('Bob');
        $this->actingAs($admin)->get('/panel/tasks?status=done')->assertOk()->assertDontSee('Договор для Korzinka');
        $this->actingAs($operator)->get('/panel/tasks')->assertForbidden();
    }

    private function task(string $title = 'Договор'): Task
    {
        return Task::create([
            'workspace_id' => $this->bot->workspace_id, 'bot_id' => $this->bot->id, 'conversation_id' => $this->group->id,
            'requested_by_contact_id' => Contact::where('external_id', (string) self::BOB)->value('id'),
            'kind' => 'agreement', 'title' => $title, 'status' => Task::OPEN,
        ]);
    }

    private function say(int $from, string $text, int $updateId, int $chatId = self::GROUP): void
    {
        $this->postUpdate($this->bot, $this->telegramUpdate($text, $updateId, [
            'from' => ['id' => $from, 'first_name' => $from === self::BOB ? 'Bob' : 'Dilnoza', 'last_name' => '', 'username' => $from === self::BOB ? 'bob' : 'dilnoza'],
            'chat' => ['id' => $chatId, 'type' => 'group', 'title' => 'RSG accounting'],
        ]))->assertNoContent();
    }

    /**
     * @param  list<array<string, mixed>>  $requests
     * @return array<string, mixed>
     */
    private function found(array $requests): array
    {
        return $this->claudeToolUse('record_requests', ['requests' => $requests]);
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function sentMessages(): array
    {
        return Http::recorded(fn (Request $request): bool => str_contains($request->url(), '/sendMessage'))
            ->map(fn (array $pair): array => $pair[0]->data())->values()->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function press(Task $task, string $choice, int $from, int $updateId = 20, int $chatId = self::GROUP): array
    {
        return [
            'update_id' => $updateId,
            'callback_query' => [
                'id' => 'cb-'.$updateId,
                'from' => ['id' => $from, 'is_bot' => false, 'first_name' => 'Someone', 'language_code' => 'ru'],
                'message' => ['message_id' => 9001, 'chat' => ['id' => $chatId, 'type' => 'group']],
                'data' => 'task:'.$task->id.':'.$choice,
            ],
        ];
    }
}
