<?php

declare(strict_types=1);

namespace App\Panel;

use App\Models\User;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Builder;

/**
 * Keeps every screen of the panel inside the workspaces the logged-in person may see.
 */
final class WorkspaceScope
{
    public static function user(): ?User
    {
        $user = auth()->user();

        return $user instanceof User ? $user : null;
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function apply(Builder $query, string $column = 'workspace_id'): Builder
    {
        $user = self::user();

        if ($user === null) {
            return $query->whereRaw('1 = 0');
        }

        $ids = $user->visibleWorkspaceIds();

        return $ids === null ? $query : $query->whereIn($column, $ids);
    }

    public static function canSee(?int $workspaceId): bool
    {
        return $workspaceId !== null && (self::user()?->canSee($workspaceId) ?? false);
    }

    /**
     * Workspaces the logged-in person may manage: id => name.
     *
     * @return array<int, string>
     */
    public static function teachableWorkspaces(): array
    {
        return self::apply(Workspace::query(), 'id')
            ->orderBy('name')
            ->get()
            ->filter(fn (Workspace $workspace): bool => self::canTeach($workspace->id))
            ->mapWithKeys(fn (Workspace $workspace): array => [$workspace->id => $workspace->name])
            ->all();
    }

    /**
     * Workspaces whose service side the logged-in person manages: id => name.
     *
     * @return array<int, string>
     */
    public static function serviceWorkspaces(): array
    {
        return self::apply(Workspace::query(), 'id')
            ->orderBy('name')
            ->get()
            ->filter(fn (Workspace $workspace): bool => self::canManageService($workspace->id))
            ->mapWithKeys(fn (Workspace $workspace): array => [$workspace->id => $workspace->name])
            ->all();
    }

    public static function canManageService(?int $workspaceId): bool
    {
        return $workspaceId !== null && (self::user()?->canManageService($workspaceId) ?? false);
    }

    public static function seesStaffScreens(): bool
    {
        return self::user()?->seesStaffScreens() ?? false;
    }

    public static function canWorkTickets(?int $workspaceId): bool
    {
        return $workspaceId !== null && (self::user()?->canWorkTickets($workspaceId) ?? false);
    }

    public static function seesBotScreens(): bool
    {
        return self::user()?->seesBotScreens() ?? false;
    }

    public static function canTeach(?int $workspaceId): bool
    {
        return $workspaceId !== null && (self::user()?->canTeach($workspaceId) ?? false);
    }

    public static function canPublish(?int $workspaceId): bool
    {
        return $workspaceId !== null && (self::user()?->canPublish($workspaceId) ?? false);
    }
}
