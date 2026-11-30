<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * What a person may do in a workspace. The owner named three roles on 2026-11-27 and the head of service on 2026-11-28.
 */
enum WorkspaceRole: string
{
    /** Does everything: settings, the bot and its knowledge, clients, tickets, publishing. */
    case Admin = 'admin';

    /** Sees everything and receives reports; changes nothing. */
    case Ceo = 'ceo';

    /** Head of the service desk: manages everything in the Service menu, not the bot and not the settings. */
    case Head = 'head';

    /** Works tickets: takes, answers, closes. Does not see the bot's screens. */
    case Operator = 'operator';

    /** May edit the bot, its knowledge, clients and contacts, and make releases live. */
    public function canTeach(): bool
    {
        return $this === self::Admin;
    }

    /** May manage the service side: chats, clients, contacts, products, our groups, employee cards. */
    public function canManageService(): bool
    {
        return $this === self::Admin || $this === self::Head;
    }

    public function canWorkTickets(): bool
    {
        return $this !== self::Ceo;
    }

    /** May open the screens of the "AI bot" menu group. */
    public function seesBotScreens(): bool
    {
        return $this === self::Admin || $this === self::Ceo;
    }

    /** May open our own groups and the cards of our employees. */
    public function seesStaffScreens(): bool
    {
        return $this !== self::Operator;
    }

    /** The access level as it is named when a role is set up: what it opens, not who the person is. */
    public function accessLabel(): string
    {
        return match ($this) {
            self::Admin => __('Full access'),
            self::Ceo => __('View only'),
            self::Head => __('Service manager'),
            self::Operator => __('Tickets only'),
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Admin => __('Admin'),
            self::Ceo => __('CEO'),
            self::Head => __('Head of service'),
            self::Operator => __('Operator'),
        };
    }
}
