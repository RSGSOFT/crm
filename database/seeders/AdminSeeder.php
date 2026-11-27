<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use RuntimeException;

/**
 * Creates the first admin from ADMIN_EMAIL and ADMIN_PASSWORD in .env:
 * php artisan db:seed --class=AdminSeeder --force
 *
 * Safe to run again: a person who already exists keeps their password.
 */
class AdminSeeder extends Seeder
{
    public function run(): void
    {
        $email = mb_strtolower(trim((string) config('bots.admin.default.email')));
        $password = (string) config('bots.admin.default.password');
        $name = trim((string) config('bots.admin.default.name')) ?: 'Admin';

        if ($email === '' && $password === '') {
            $this->command?->warn('ADMIN_EMAIL and ADMIN_PASSWORD are empty in .env: no admin was created.');

            return;
        }

        $check = Validator::make(
            ['email' => $email, 'password' => $password],
            ['email' => 'required|email', 'password' => ['required', Password::min(10)]],
        );

        if ($check->fails()) {
            throw new RuntimeException('ADMIN_EMAIL must be an email address and ADMIN_PASSWORD at least 10 characters long.');
        }

        $user = User::where('email', $email)->first();

        if ($user !== null) {
            $user->forceFill(['is_platform_admin' => true])->save();
            $this->command?->info("{$email} already exists: made an admin, password left as it is.");

            return;
        }

        (new User)->forceFill([
            'name' => $name,
            'email' => $email,
            'password' => Hash::make($password),
            'is_platform_admin' => true,
        ])->save();

        $this->command?->info("Admin {$email} created. Log in at /panel, then remove ADMIN_PASSWORD from .env.");
    }
}
