<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use RuntimeException;
use Tests\TestCase;

class AdminSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_seeder_creates_the_admin_from_the_env_settings(): void
    {
        config(['bots.admin.default' => ['email' => ' Boss@Example.uz ', 'password' => 'correct horse battery', 'name' => 'Boss']]);

        $this->artisan('db:seed')->assertSuccessful();

        $admin = User::sole();
        $this->assertSame('boss@example.uz', $admin->email);
        $this->assertSame('Boss', $admin->name);
        $this->assertTrue($admin->is_platform_admin);
        $this->assertTrue(Hash::check('correct horse battery', $admin->password));
        $this->actingAs($admin)->get('/panel')->assertOk();
    }

    public function test_running_it_again_keeps_the_password_the_person_has_set(): void
    {
        config(['bots.admin.default' => ['email' => 'boss@example.uz', 'password' => 'correct horse battery', 'name' => 'Boss']]);
        $this->artisan('db:seed', ['--class' => 'AdminSeeder']);
        User::sole()->forceFill(['password' => Hash::make('my own new password'), 'is_platform_admin' => false])->save();

        $this->artisan('db:seed', ['--class' => 'AdminSeeder'])->assertSuccessful();

        $admin = User::sole();
        $this->assertTrue(Hash::check('my own new password', $admin->password));
        $this->assertTrue($admin->is_platform_admin);
    }

    public function test_without_settings_nobody_is_created_and_a_weak_password_is_refused(): void
    {
        config(['bots.admin.default' => ['email' => null, 'password' => null, 'name' => null]]);
        $this->artisan('db:seed')->assertSuccessful();
        $this->assertSame(0, User::count());

        config(['bots.admin.default' => ['email' => 'boss@example.uz', 'password' => 'short', 'name' => null]]);

        try {
            $this->artisan('db:seed')->run();
            $this->fail('A short password must be refused.');
        } catch (RuntimeException $exception) {
            $this->assertStringContainsString('at least 10 characters', $exception->getMessage());
        }

        $this->assertSame(0, User::count());
    }
}
