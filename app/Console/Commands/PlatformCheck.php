<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Platform\CheckResult;
use App\Support\Platform\CheckStatus;
use App\Support\Platform\PlatformChecker;
use Illuminate\Console\Command;

class PlatformCheck extends Command
{
    protected $signature = 'platform:check {--no-network : Skip the outgoing HTTPS checks}';

    protected $description = 'Check that the hosting meets the platform requirements and print a report';

    public function handle(PlatformChecker $checker): int
    {
        $results = $checker->run(withNetwork: ! $this->option('no-network'));

        $this->table(
            ['Group', 'Check', 'Status', 'Details'],
            array_map(
                static fn (CheckResult $result): array => [$result->group, $result->name, $result->status->value, $result->details],
                $results,
            ),
        );

        $failed = $this->count($results, CheckStatus::Fail);

        $this->line(sprintf(
            'OK: %d, WARN: %d, FAIL: %d, MANUAL: %d',
            $this->count($results, CheckStatus::Ok),
            $this->count($results, CheckStatus::Warn),
            $failed,
            $this->count($results, CheckStatus::Manual),
        ));
        $this->line('MANUAL items are described in docs/HOSTING_CHECK.md.');

        return $failed === 0 ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @param  list<CheckResult>  $results
     */
    private function count(array $results, CheckStatus $status): int
    {
        return count(array_filter($results, static fn (CheckResult $result): bool => $result->status === $status));
    }
}
