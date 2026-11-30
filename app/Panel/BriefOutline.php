<?php

declare(strict_types=1);

namespace App\Panel;

/**
 * The headings an admin fills in when describing a group, an employee, a client or our company for the model.
 */
final class BriefOutline
{
    public static function group(): string
    {
        return implode("\n\n", [
            __('Aim of the group:'),
            __('Who is in it and who is responsible for what:'),
            __('What is usually discussed:'),
            __('Tasks that come up here:'),
            __('What the bot may do and must never do here:'),
            __('Our words and abbreviations:'),
            __('Language of the group:'),
        ]);
    }

    public static function employee(): string
    {
        return implode("\n\n", [
            __('Position and what they do:'),
            __('What they are responsible for:'),
            __('Clients and groups they work with:'),
            __('What they decide themselves and what they pass on:'),
            __('Working hours:'),
            __('Languages they write in:'),
        ]);
    }

    public static function position(): string
    {
        return implode("\n\n", [
            __('What they answer for:'),
            __('What they are asked about and what tasks go to them:'),
            __('What is not their work and who does it:'),
            __('What they decide themselves and what they pass on:'),
        ]);
    }

    public static function client(): string
    {
        return implode("\n\n", [
            __('What the company does:'),
            __('Shops, branches and what equipment matters most:'),
            __('Who writes to us and what they usually ask:'),
            __('What was agreed with them (service terms, visiting hours):'),
            __('What to be careful about:'),
            __('Language they write in:'),
        ]);
    }

    public static function ourCompany(): string
    {
        return implode("\n\n", [
            __('What our company does:'),
            __('What we sell and what we service:'),
            __('Our teams and who is responsible for what:'),
            __('Working hours and how fast we answer:'),
            __('What we never promise or say to clients:'),
            __('Our words and abbreviations:'),
        ]);
    }
}
