<?php

declare(strict_types=1);

namespace App\Console\Commands\Concerns;

use App\Models\Bot;
use Illuminate\Support\Str;

trait FindsBot
{
    /**
     * Finds a bot by the id or uuid given on the command line; prints an error when there is none.
     */
    protected function findBot(string $key): ?Bot
    {
        $bot = Str::isUuid($key) ? Bot::where('uuid', $key)->first() : (ctype_digit($key) ? Bot::find((int) $key) : null);

        if ($bot === null) {
            $this->error("Bot [{$key}] not found.");
        }

        return $bot;
    }
}
