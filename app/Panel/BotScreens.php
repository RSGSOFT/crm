<?php

declare(strict_types=1);

namespace App\Panel;

use App\Models\Bot;

/**
 * What the screens of the "AI bot" menu group share: who may open them and
 * which bots a person may pick.
 */
final class BotScreens
{
    /**
     * Operators work tickets only: the bot's screens are for admins and the CEO.
     */
    public static function authorize(): void
    {
        abort_unless(WorkspaceScope::seesBotScreens(), 403);
    }

    /**
     * A bot of a workspace the person belongs to; any other bot does not exist for them.
     * With $teach the person must also be allowed to change it.
     */
    public static function bot(int|string $key, bool $teach = false, string $column = 'id'): Bot
    {
        self::authorize();

        $bot = WorkspaceScope::apply(Bot::query())->where($column, $key)->firstOrFail();

        abort_if($teach && ! WorkspaceScope::canTeach($bot->workspace_id), 403);

        return $bot;
    }

    /**
     * Bots the logged-in person may teach: id => name.
     *
     * @return array<int, string>
     */
    public static function teachable(): array
    {
        return WorkspaceScope::apply(Bot::query())
            ->orderBy('name')
            ->get(['id', 'name', 'workspace_id'])
            ->filter(fn (Bot $bot): bool => WorkspaceScope::canTeach($bot->workspace_id))
            ->mapWithKeys(fn (Bot $bot): array => [$bot->id => $bot->name])
            ->all();
    }

    /**
     * Bots the logged-in person may see (the filter of a list): id => name.
     *
     * @return array<int, string>
     */
    public static function visible(): array
    {
        return WorkspaceScope::apply(Bot::query())->orderBy('name')->pluck('name', 'id')->all();
    }
}
