<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DevAutoLoginTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        User::factory()->create(['email' => 'dev@example.test', 'is_platform_admin' => true]);
        config(['bots.admin.auto_login' => 'dev@example.test']);
    }

    public function test_on_a_developer_machine_the_panel_opens_without_the_login_form(): void
    {
        $this->app['env'] = 'local';

        $this->get('/panel')->assertOk();
        $this->assertAuthenticated();
    }

    public function test_outside_a_developer_machine_the_setting_is_ignored(): void
    {
        foreach (['production', 'staging', 'testing'] as $environment) {
            $this->app['env'] = $environment;

            $this->get('/panel')->assertRedirect('/panel/login');
            $this->assertGuest();
        }
    }

    public function test_without_the_setting_the_login_form_stays(): void
    {
        $this->app['env'] = 'local';
        config(['bots.admin.auto_login' => null]);

        $this->get('/panel')->assertRedirect('/panel/login');
        $this->assertGuest();
    }
}
