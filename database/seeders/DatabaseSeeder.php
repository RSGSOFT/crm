<?php

declare(strict_types=1);

namespace Database\Seeders;

use Illuminate\Database\Seeder;

/**
 * What every install needs: php artisan db:seed --force
 * Demo data for a developer machine is separate: --class=DemoSeeder.
 */
class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $this->call(AdminSeeder::class);
        $this->call(BotSeeder::class);
    }
}
