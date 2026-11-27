<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Channels\Exceptions\ChannelException;
use App\Channels\Telegram\TelegramChannel;
use App\Models\Bot;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class BotsSetWebhook extends Command
{
    protected $signature = 'bots:set-webhook {bot : Bot id or uuid} {--url= : Public base URL, when APP_URL is not the public one}';

    protected $description = 'Register the bot webhook (with its secret token) in Telegram';

    public function handle(TelegramChannel $telegram): int
    {
        $key = (string) $this->argument('bot');
        $bot = Str::isUuid($key) ? Bot::where('uuid', $key)->first() : Bot::find((int) $key);

        if ($bot === null) {
            $this->error("Bot [{$key}] not found.");

            return self::FAILURE;
        }

        $path = route('telegram.webhook', ['bot' => $bot->uuid], absolute: false);
        $base = rtrim((string) ($this->option('url') ?: config('app.url')), '/');
        $url = $base.$path;

        if (! str_starts_with($url, 'https://')) {
            $this->error("Telegram accepts only HTTPS webhooks, got: {$url}. Set APP_URL or pass --url=https://...");

            return self::FAILURE;
        }

        try {
            $telegram->setWebhook($bot, $url);
        } catch (ChannelException $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Webhook set for bot #{$bot->id}: {$url}");

        return self::SUCCESS;
    }
}
