<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What a person may do in a workspace. The owner named the three roles on 2026-11-27.
 */
enum WorkspaceRole: string
{
    /** Does everything: settings, the bot and its knowledge, clients, tickets, publishing. */
    case Admin = 'admin';

    /** Sees everything and receives reports; changes nothing. */
    case Ceo = 'ceo';

    /** Works tickets: takes, answers, closes. Does not see the bot's screens. */
    case Operator = 'operator';

    /** May edit the bot, its knowledge, clients and contacts, and make releases live. */
    public function canTeach(): bool
    {
        return $this === self::Admin;
    }

    public function canWorkTickets(): bool
    {
        return $this !== self::Ceo;
    }

    /** May open the screens of the "AI bot" menu group. */
    public function seesBotScreens(): bool
    {
        return $this !== self::Operator;
    }
}
