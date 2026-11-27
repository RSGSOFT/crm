<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Bot;
use App\Models\User;
use App\Support\Platform\TaskMonitor;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Tests\TestCase;

class TaskMonitorTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_scheduled_task_is_monitored(): void
    {
        $scheduled = array_map(fn ($event): string => (string) $event->description, app(Schedule::class)->events());
        sort($scheduled);
        $monitored = array_keys(TaskMonitor::TASKS);
        sort($monitored);

        $this->assertSame($monitored, $scheduled, 'A task in routes/console.php must also be in TaskMonitor::TASKS, and the other way round.');
    }

    public function test_a_run_is_recorded_and_a_failure_is_remembered_after_the_next_success(): void
    {
        $monitor = app(TaskMonitor::class);
        $this->assertSame('never', $this->state($monitor, 'crm:ask-if-solved'));

        TaskMonitor::run('crm:ask-if-solved', fn () => null);
        $this->assertSame('ok', $this->state($monitor, 'crm:ask-if-solved'));

        try {
            TaskMonitor::run('crm:ask-if-solved', fn () => throw new RuntimeException('Telegram is down'));
            $this->fail('The failure must be thrown on, so the scheduler logs it.');
        } catch (RuntimeException) {
        }

        $row = collect($monitor->tasks())->firstWhere('name', 'crm:ask-if-solved');
        $this->assertSame('failed', $row['state']);
        $this->assertSame('Telegram is down', $row['error']);

        TaskMonitor::run('crm:ask-if-solved', fn () => null);
        $row = collect($monitor->tasks())->firstWhere('name', 'crm:ask-if-solved');
        $this->assertSame('ok', $row['state']);
        $this->assertSame('Telegram is down', $row['last_error']);

        $this->travel(40)->minutes();
        $this->assertSame('late', $this->state($monitor, 'crm:ask-if-solved'), 'A task that stopped starting is late.');
    }

    public function test_the_scheduler_run_marks_cron_alive(): void
    {
        $monitor = app(TaskMonitor::class);
        $this->assertFalse($monitor->cronIsAlive());

        $this->artisan('schedule:run')->assertSuccessful();

        $this->assertTrue($monitor->cronIsAlive());
        $this->assertSame('ok', $this->state($monitor, 'platform:heartbeat'));

        $this->travel(10)->minutes();
        $this->assertFalse($monitor->cronIsAlive());
    }

    public function test_the_page_shows_cron_tasks_and_failed_jobs_to_an_admin_only(): void
    {
        $bot = Bot::factory()->create();
        TaskMonitor::run('bots:queue', fn () => null);
        DB::table('failed_jobs')->insert([
            'uuid' => 'u-1', 'connection' => 'database', 'queue' => 'default',
            'payload' => json_encode(['displayName' => 'App\\Jobs\\ProcessIncomingMessage']),
            'exception' => "RuntimeException: Claude did not answer\n#0 stack", 'failed_at' => now(),
        ]);

        $this->actingAs($this->member($bot, 'operator'))->get('/panel/settings/tasks')->assertForbidden();
        $this->actingAs($this->member($bot, 'ceo'))->get('/panel/settings/tasks')->assertForbidden();

        $this->actingAs($this->member($bot, 'admin'))->get('/panel/settings/tasks')
            ->assertOk()
            ->assertSee('Not running')
            ->assertSee('Answer waiting messages and run checks')
            ->assertSee('Never ran')
            ->assertSee('ProcessIncomingMessage')
            ->assertSee('RuntimeException: Claude did not answer')
            ->assertDontSee('#0 stack');

        Cache::put((string) config('bots.scheduler.heartbeat_key'), now()->toIso8601String());
        $this->get('/panel/settings/tasks')->assertSee('Background tasks');
    }

    private function state(TaskMonitor $monitor, string $name): string
    {
        return collect($monitor->tasks())->firstWhere('name', $name)['state'];
    }

    private function member(Bot $bot, string $role): User
    {
        $user = User::factory()->create();
        $user->workspaces()->attach($bot->workspace_id, ['role' => $role]);

        return $user;
    }
}
