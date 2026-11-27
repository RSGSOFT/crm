<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Channels\Exceptions\ChannelException;
use App\Channels\Telegram\BotInstaller;
use Illuminate\Database\Seeder;

/**
 * Creates the Telegram bot from TELEGRAM_BOT_TOKEN in .env:
 * php artisan db:seed --class=BotSeeder --force
 *
 * Safe to run again: an existing bot only gets a changed token stored.
 */
class BotSeeder extends Seeder
{
    public function run(BotInstaller $installer): void
    {
        try {
            $bot = $installer->fromEnv();
        } catch (ChannelException $exception) {
            $this->command?->error('Telegram did not accept TELEGRAM_BOT_TOKEN: '.$exception->getMessage());

            return;
        }

        if ($bot === null) {
            $this->command?->warn('TELEGRAM_BOT_TOKEN is empty in .env: no bot was created.');

            return;
        }

        $this->command?->info("Bot @{$bot->username} is ready. Connect it to Telegram in the panel: Settings -> Telegram webhook.");
    }
}
