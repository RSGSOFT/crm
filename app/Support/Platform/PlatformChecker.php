<?php

declare(strict_types=1);

namespace App\Support\Platform;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Checks everything about the hosting that can be verified from code.
 * What cannot be verified from the CLI is reported as MANUAL and described
 * in docs/HOSTING_CHECK.md.
 */
final class PlatformChecker
{
    private const string MIN_PHP = '8.3.0';

    private const string MIN_MYSQL = '5.7.0';

    private const string MIN_MARIADB = '10.3.0';

    /** @var list<string> */
    private const array REQUIRED_EXTENSIONS = ['curl', 'openssl', 'mbstring', 'pdo_mysql', 'fileinfo', 'ctype', 'tokenizer'];

    /** @var list<string> */
    private const array DATABASE_DRIVER_TABLES = ['cache', 'cache_locks', 'jobs', 'failed_jobs', 'sessions'];

    /**
     * @return list<CheckResult>
     */
    public function run(bool $withNetwork = true): array
    {
        $results = [
            $this->phpVersion(),
            ...$this->extensions(),
            $this->timeLimit(),
            $this->procOpen(),
            $this->finishRequest(),
            $this->database(),
            ...$this->drivers(),
            $this->driverTables(),
            $this->cacheLock(),
            $this->storageWritable(),
            $this->appKey(),
            $this->debugMode(),
            $this->anthropicKey(),
            $this->timingInvariant(),
            $this->schedulerHeartbeat(),
        ];

        if ($withNetwork) {
            $results[] = $this->outgoingHttps('api.anthropic.com', rtrim((string) config('bots.llm.claude.base_url'), '/').'/v1/models');
            $results[] = $this->outgoingHttps('api.telegram.org', rtrim((string) config('bots.telegram.base_url'), '/').'/');
        }

        return $results;
    }

    private function phpVersion(): CheckResult
    {
        $details = PHP_VERSION.' ('.PHP_SAPI.')';

        return version_compare(PHP_VERSION, self::MIN_PHP, '>=')
            ? CheckResult::ok('PHP', 'Version', $details)
            : CheckResult::fail('PHP', 'Version', $details.', need '.self::MIN_PHP.'+');
    }

    /**
     * @return list<CheckResult>
     */
    private function extensions(): array
    {
        $missing = array_values(array_filter(
            self::REQUIRED_EXTENSIONS,
            static fn (string $extension): bool => ! extension_loaded($extension),
        ));

        if ($missing === []) {
            return [CheckResult::ok('PHP', 'Extensions', implode(', ', self::REQUIRED_EXTENSIONS))];
        }

        return [CheckResult::fail('PHP', 'Extensions', 'missing: '.implode(', ', $missing))];
    }

    private function timeLimit(): CheckResult
    {
        $limit = (int) ini_get('max_execution_time');
        $budget = (int) config('bots.agent.total_budget');
        $details = 'max_execution_time='.$limit.' (CLI), agent budget '.$budget.' s';

        if ($this->isDisabled('set_time_limit')) {
            return CheckResult::warn('PHP', 'set_time_limit()', 'disabled by the hosting; '.$details.'. Web limit must be above the agent budget, see HOSTING_CHECK');
        }

        return CheckResult::ok('PHP', 'set_time_limit()', 'available; '.$details);
    }

    private function procOpen(): CheckResult
    {
        if ($this->isDisabled('proc_open')) {
            return CheckResult::warn('PHP', 'proc_open()', 'disabled: the scheduler must run commands in-process (Schedule::call), not as sub-processes');
        }

        return CheckResult::ok('PHP', 'proc_open()', 'available');
    }

    private function finishRequest(): CheckResult
    {
        if (function_exists('fastcgi_finish_request')) {
            return CheckResult::ok('PHP', 'Respond then work', 'fastcgi_finish_request() exists');
        }

        if (function_exists('litespeed_finish_request')) {
            return CheckResult::ok('PHP', 'Respond then work', 'litespeed_finish_request() exists');
        }

        return CheckResult::manual('PHP', 'Respond then work', 'not visible from '.PHP_SAPI.'; check from the web, HOSTING_CHECK section 5');
    }

    private function database(): CheckResult
    {
        try {
            $driver = DB::connection()->getDriverName();

            if (! in_array($driver, ['mysql', 'mariadb'], true)) {
                return $this->failInProduction('Database', 'Server', 'driver "'.$driver.'": production needs MySQL/MariaDB (FULLTEXT)');
            }

            $version = (string) DB::selectOne('select version() as v')->v;
            $isMariaDb = str_contains(strtolower($version), 'mariadb');
            $minimum = $isMariaDb ? self::MIN_MARIADB : self::MIN_MYSQL;
            $numeric = preg_match('/\d+\.\d+\.\d+/', $version, $match) === 1 ? $match[0] : '0.0.0';
            $details = ($isMariaDb ? 'MariaDB ' : 'MySQL ').$version;

            return version_compare($numeric, $minimum, '>=')
                ? CheckResult::ok('Database', 'Server', $details.', InnoDB FULLTEXT supported')
                : CheckResult::fail('Database', 'Server', $details.', need '.$minimum.'+');
        } catch (Throwable $exception) {
            return CheckResult::fail('Database', 'Server', 'no connection: '.$exception->getMessage());
        }
    }

    /**
     * @return list<CheckResult>
     */
    private function drivers(): array
    {
        $drivers = [
            'Cache store' => (string) config('cache.default'),
            'Queue connection' => (string) config('queue.default'),
            'Session driver' => (string) config('session.driver'),
        ];

        $results = [];

        foreach ($drivers as $name => $driver) {
            $results[] = $driver === 'database'
                ? CheckResult::ok('Drivers', $name, 'database')
                : $this->failInProduction('Drivers', $name, '"'.$driver.'", must be "database" on the hosting');
        }

        return $results;
    }

    private function driverTables(): CheckResult
    {
        try {
            $missing = array_values(array_filter(
                self::DATABASE_DRIVER_TABLES,
                static fn (string $table): bool => ! Schema::hasTable($table),
            ));
        } catch (Throwable $exception) {
            return CheckResult::fail('Drivers', 'Tables', $exception->getMessage());
        }

        return $missing === []
            ? CheckResult::ok('Drivers', 'Tables', implode(', ', self::DATABASE_DRIVER_TABLES))
            : CheckResult::fail('Drivers', 'Tables', 'missing: '.implode(', ', $missing).' (run php artisan migrate)');
    }

    private function cacheLock(): CheckResult
    {
        try {
            $lock = Cache::lock('platform:check', 5);

            if (! $lock->get()) {
                return CheckResult::warn('Drivers', 'Cache lock', 'could not acquire, another check is running?');
            }

            $secondAttempt = Cache::lock('platform:check', 5)->get();
            $lock->release();

            return $secondAttempt
                ? CheckResult::fail('Drivers', 'Cache lock', 'the same lock was acquired twice')
                : CheckResult::ok('Drivers', 'Cache lock', 'acquire, refuse second, release');
        } catch (Throwable $exception) {
            return CheckResult::fail('Drivers', 'Cache lock', $exception->getMessage());
        }
    }

    private function storageWritable(): CheckResult
    {
        $paths = [storage_path('app'), storage_path('framework'), storage_path('logs'), base_path('bootstrap/cache')];
        $notWritable = array_values(array_filter($paths, static fn (string $path): bool => ! is_writable($path)));

        return $notWritable === []
            ? CheckResult::ok('App', 'Writable folders', 'storage, bootstrap/cache')
            : CheckResult::fail('App', 'Writable folders', 'not writable: '.implode(', ', $notWritable));
    }

    private function appKey(): CheckResult
    {
        return filled(config('app.key'))
            ? CheckResult::ok('App', 'APP_KEY', 'set (encrypts bot tokens)')
            : CheckResult::fail('App', 'APP_KEY', 'empty, run php artisan key:generate');
    }

    private function debugMode(): CheckResult
    {
        if (app()->isProduction() && config('app.debug')) {
            return CheckResult::fail('App', 'APP_DEBUG', 'true in production: error pages would show secrets');
        }

        return CheckResult::ok('App', 'APP_DEBUG', config('app.debug') ? 'true ('.app()->environment().')' : 'false');
    }

    private function anthropicKey(): CheckResult
    {
        return filled(config('bots.llm.claude.api_key'))
            ? CheckResult::ok('App', 'ANTHROPIC_API_KEY', 'set')
            : $this->failInProduction('App', 'ANTHROPIC_API_KEY', 'empty in .env');
    }

    private function timingInvariant(): CheckResult
    {
        $llmTimeout = (int) config('bots.llm.claude.timeout');
        $budget = (int) config('bots.agent.total_budget');
        $lock = (int) config('bots.agent.lock_seconds');
        $stuckAfter = (int) config('bots.recovery.stuck_after');
        $workerMaxTime = (int) config('bots.queue.worker_max_time');
        $details = "llm {$llmTimeout} < budget {$budget} < lock {$lock} < stuck {$stuckAfter}; budget < worker {$workerMaxTime}";

        $holds = $llmTimeout < $budget && $budget < $lock && $lock < $stuckAfter && $budget < $workerMaxTime;

        return $holds
            ? CheckResult::ok('App', 'Timing', $details)
            : CheckResult::fail('App', 'Timing', 'broken order, a slow answer may be sent twice: '.$details);
    }

    private function schedulerHeartbeat(): CheckResult
    {
        try {
            $lastRun = Cache::get((string) config('bots.scheduler.heartbeat_key'));
        } catch (Throwable $exception) {
            return CheckResult::fail('Cron', 'schedule:run', $exception->getMessage());
        }

        if ($lastRun === null) {
            return CheckResult::manual('Cron', 'schedule:run', 'no heartbeat yet: add the cron line and run this check again in 2 minutes');
        }

        $age = (int) Carbon::parse($lastRun)->diffInSeconds(now(), true);

        return $age <= 120
            ? CheckResult::ok('Cron', 'schedule:run', 'last run '.$age.' s ago')
            : CheckResult::fail('Cron', 'schedule:run', 'last run '.$age.' s ago, cron is not firing every minute');
    }

    private function outgoingHttps(string $name, string $url): CheckResult
    {
        try {
            $startedAt = microtime(true);
            $status = Http::connectTimeout(5)->timeout(10)->get($url)->status();
            $elapsed = (int) round((microtime(true) - $startedAt) * 1000);

            return CheckResult::ok('Network', $name, 'reachable, HTTP '.$status.', '.$elapsed.' ms');
        } catch (Throwable $exception) {
            return CheckResult::fail('Network', $name, 'not reachable: '.$exception->getMessage());
        }
    }

    private function failInProduction(string $group, string $name, string $details): CheckResult
    {
        return app()->isProduction()
            ? CheckResult::fail($group, $name, $details)
            : CheckResult::warn($group, $name, $details.' (allowed outside production)');
    }

    private function isDisabled(string $function): bool
    {
        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));

        return ! function_exists($function) || in_array($function, $disabled, true);
    }
}
