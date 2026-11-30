<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\WorkspaceRole;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * A person who logs into the panel. A platform admin sees every
 * workspace; anyone else sees the workspaces they are a member of.
 */
#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_platform_admin' => 'boolean',
        ];
    }

    /**
     * A platform admin, or a member of at least one workspace.
     */
    public function canOpenPanel(): bool
    {
        return $this->is_platform_admin || $this->workspaces()->exists();
    }

    public function workspaces(): BelongsToMany
    {
        return $this->belongsToMany(Workspace::class, 'workspace_user')->withPivot(['role'])->withTimestamps();
    }

    /**
     * Ids of the workspaces this person may see; null means all of them.
     *
     * @return list<int>|null
     */
    public function visibleWorkspaceIds(): ?array
    {
        return $this->is_platform_admin ? null : $this->workspaces()->pluck('workspaces.id')->map(fn ($id): int => (int) $id)->all();
    }

    public function canSee(int $workspaceId): bool
    {
        return $this->is_platform_admin || $this->membership($workspaceId) !== null;
    }

    /**
     * May edit prompts, knowledge and settings in the workspace.
     */
    public function canTeach(int $workspaceId): bool
    {
        return $this->is_platform_admin || ($this->role($workspaceId)?->canTeach() ?? false);
    }

    /**
     * May manage chats, clients, contacts, products, our groups and employee cards in the workspace.
     */
    public function canManageService(int $workspaceId): bool
    {
        return $this->is_platform_admin || ($this->role($workspaceId)?->canManageService() ?? false);
    }

    /**
     * May take, assign and close tickets in the workspace.
     */
    public function canWorkTickets(int $workspaceId): bool
    {
        return $this->is_platform_admin || ($this->role($workspaceId)?->canWorkTickets() ?? false);
    }

    /**
     * May open the screens of the bot (bots, knowledge, test questions, checks, chats) in at least one workspace.
     */
    public function seesBotScreens(): bool
    {
        return $this->is_platform_admin
            || $this->workspaces->contains(fn (Workspace $workspace): bool => WorkspaceRole::tryFrom((string) $workspace->pivot->role)?->seesBotScreens() ?? false);
    }

    /**
     * May open our own groups and the cards of our employees in at least one workspace.
     */
    public function seesStaffScreens(): bool
    {
        return $this->is_platform_admin
            || $this->workspaces->contains(fn (Workspace $workspace): bool => WorkspaceRole::tryFrom((string) $workspace->pivot->role)?->seesStaffScreens() ?? false);
    }

    public function role(int $workspaceId): ?WorkspaceRole
    {
        return WorkspaceRole::tryFrom((string) $this->membership($workspaceId)?->pivot->role);
    }

    /**
     * May make a release live or roll one back in the workspace.
     */
    public function canPublish(int $workspaceId): bool
    {
        return $this->canTeach($workspaceId);
    }

    private function membership(int $workspaceId): ?Workspace
    {
        return $this->workspaces->firstWhere('id', $workspaceId);
    }
}
