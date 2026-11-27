<?php

declare(strict_types=1);

namespace App\Agent\Exceptions;

use App\Models\Bot;
use RuntimeException;

final class NoPublishedPrompt extends RuntimeException
{
    public static function for(Bot $bot): self
    {
        return new self("Bot [{$bot->id}] has no published prompt version.");
    }
}
