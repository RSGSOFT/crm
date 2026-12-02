<?php

declare(strict_types=1);

namespace App\Support\Platform;

use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Remembers when each scheduled task last ran and how it ended, so the panel
 * can show whether the background work of the system is alive.
 *
 * The record of a task is one cache entry; no history is kept.
 */
final class TaskMonitor
{
    /** Name of every scheduled task => how often it must run, in minutes. */
    public const array TASKS = [
        'platform:heartbeat' => 1,
        'bots:queue' => 1,
        'bots:recover-stuck' => 1,
        'bots:eval-recover' => 1,
        'voice:transcribe' => 1,
        'crm:sort-tickets' => 1,
        'crm:ask-if-solved' => 5,
        'crm:close-silent-tickets' => 10,
        'crm:ticket-reports' => 1,
        'crm:staff-reports' => 1,
        'crm:employee-notes' => 1,
        'crm:find-tasks' => 1,
        'crm:remind-tasks' => 1,
    ];

    private const string PREFIX = 'platform:task:';

    /**
     * Runs a scheduled task and records the outcome. A failure is recorded and thrown on.
     */
    public static function run(string $name, Closure $task): void
    {
        $started = now();
        $previous = (array) Cache::get(self::PREFIX.$name, []);
        $record = [
            'started_at' => $started->toIso8601String(),
            'finished_at' => null,
            'duration_ms' => null,
            'ok' => null,
            'error' => null,
            'last_failed_at' => $previous['last_failed_at'] ?? null,
            'last_error' => $previous['last_error'] ?? null,
        ];

        Cache::put(self::PREFIX.$name, $record, now()->addDays(30));

        try {
            $task();
            $record['ok'] = true;
        } catch (Throwable $exception) {
            $record['ok'] = false;
            $record['error'] = mb_substr($exception->getMessage(), 0, 300);
            $record['last_failed_at'] = now()->toIso8601String();
            $record['last_error'] = $record['error'];

            throw $exception;
        } finally {
            $record['finished_at'] = now()->toIso8601String();
            $record['duration_ms'] = (int) round($started->diffInMilliseconds(now()));
            Cache::put(self::PREFIX.$name, $record, now()->addDays(30));
        }
    }

    /**
     * One row per scheduled task, for the panel.
     *
     * @return list<array{name: string, label: string, every: int, state: string, started_at: ?Carbon, duration_ms: ?int, error: ?string, last_failed_at: ?Carbon, last_error: ?string}>
     */
    public function tasks(): array
    {
        $rows = [];

        foreach (self::TASKS as $name => $every) {
            $record = (array) Cache::get(self::PREFIX.$name, []);
            $started = isset($record['started_at']) ? Carbon::parse($record['started_at']) : null;

            $rows[] = [
                'name' => $name,
                'label' => self::label($name),
                'every' => $every,
                'state' => $this->state($record, $started, $every),
                'started_at' => $started,
                'duration_ms' => $record['duration_ms'] ?? null,
                'error' => $record['error'] ?? null,
                'last_failed_at' => isset($record['last_failed_at']) ? Carbon::parse($record['last_failed_at']) : null,
                'last_error' => $record['last_error'] ?? null,
            ];
        }

        return $rows;
    }

    /**
     * When cron last started the scheduler; null when it never has.
     */
    public function heartbeat(): ?Carbon
    {
        $value = Cache::get((string) config('bots.scheduler.heartbeat_key'));

        return is_string($value) ? Carbon::parse($value) : null;
    }

    public function cronIsAlive(): bool
    {
        return $this->heartbeat()?->gt(now()->subMinutes(3)) ?? false;
    }

    /**
     * @return array{waiting: int, oldest: ?Carbon, failed: int, failures: list<array{job: string, failed_at: Carbon, error: string}>}
     */
    public function queue(): array
    {
        $oldest = DB::table('jobs')->min('created_at');

        return [
            'waiting' => DB::table('jobs')->count(),
            'oldest' => $oldest === null ? null : Carbon::createFromTimestamp((int) $oldest),
            'failed' => DB::table('failed_jobs')->count(),
            'failures' => DB::table('failed_jobs')->orderByDesc('id')->limit(10)->get()->map(fn (object $job): array => [
                'job' => class_basename((string) (json_decode((string) $job->payload, true)['displayName'] ?? '?')),
                'failed_at' => Carbon::parse($job->failed_at),
                'error' => mb_substr(strtok((string) $job->exception, "\n") ?: '', 0, 300),
            ])->all(),
        ];
    }

    public static function label(string $name): string
    {
        return match ($name) {
            'platform:heartbeat' => __('Cron heartbeat'),
            'bots:queue' => __('Answer waiting messages and run checks'),
            'bots:recover-stuck' => __('Retry stuck messages'),
            'bots:eval-recover' => __('Resume stalled checks'),
            'voice:transcribe' => __('Turn waiting voice messages into text'),
            'crm:sort-tickets' => __('Sort new messages into tickets'),
            'crm:ask-if-solved' => __('Ask clients whether the question is solved'),
            'crm:close-silent-tickets' => __('Close tickets after a long silence'),
            'crm:employee-notes' => __('Write the evening notes about employees'),
            'crm:ticket-reports' => __('Write the AI solution and report of tickets'),
            'crm:staff-reports' => __('Ask employees how tickets solved outside the chat were solved'),
            'crm:find-tasks' => __('Find requests to the accountant in the accounting group'),
            'crm:remind-tasks' => __('Remind the accounting group about open tasks'),
            default => $name,
        };
    }

    /**
     * ok, failed, running, unfinished (started long ago and never ended), late (did not start in time) or never.
     *
     * @param  array<string, mixed>  $record
     */
    private function state(array $record, ?Carbon $started, int $every): string
    {
        if ($started === null) {
            return 'never';
        }

        if (($record['finished_at'] ?? null) === null) {
            return $started->gt(now()->subMinutes(2)) ? 'running' : 'unfinished';
        }

        if ($started->lt(now()->subMinutes($every * 3 + 2))) {
            return 'late';
        }

        return ($record['ok'] ?? false) ? 'ok' : 'failed';
    }
}
