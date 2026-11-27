<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PlatformCheckCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_it_reports_reachable_services_and_passes_outside_production(): void
    {
        Http::fake(['*' => Http::response('', 401)]);

        $this->artisan('platform:check')
            ->expectsOutputToContain('api.anthropic.com')
            ->expectsOutputToContain('api.telegram.org')
            ->assertSuccessful();

        Http::assertSentCount(2);
    }

    public function test_it_skips_network_checks_on_request(): void
    {
        Http::fake();

        $this->artisan('platform:check --no-network')->assertSuccessful();

        Http::assertNothingSent();
    }

    public function test_it_fails_when_the_timing_order_is_broken(): void
    {
        config(['bots.agent.total_budget' => 100]);

        $this->artisan('platform:check --no-network')
            ->expectsOutputToContain('a slow answer may be sent twice')
            ->assertFailed();
    }

    public function test_it_fails_when_cron_stopped_firing(): void
    {
        Cache::put(config('bots.scheduler.heartbeat_key'), now()->subMinutes(10)->toIso8601String());

        $this->artisan('platform:check --no-network')
            ->expectsOutputToContain('cron is not firing every minute')
            ->assertFailed();
    }

    public function test_wrong_drivers_fail_in_production(): void
    {
        $this->app['env'] = 'production';
        config(['app.debug' => false, 'queue.default' => 'sync']);

        $this->artisan('platform:check --no-network')
            ->expectsOutputToContain('must be "database" on the hosting')
            ->assertFailed();
    }
}
