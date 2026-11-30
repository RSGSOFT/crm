<?php

declare(strict_types=1);

namespace App\Livewire\Panel\Positions;

use App\Models\Position;
use App\Panel\WorkspaceScope;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * The positions of our people: a list the workspace keeps itself, with a description for the model.
 */
#[Layout('layouts.panel')]
class Index extends Component
{
    public function mount(): void
    {
        abort_unless(WorkspaceScope::seesStaffScreens(), 403);

        foreach (array_keys(WorkspaceScope::serviceWorkspaces()) as $workspaceId) {
            Position::ensureDefaults((int) $workspaceId);
        }
    }

    public function render(): View
    {
        abort_unless(WorkspaceScope::seesStaffScreens(), 403);

        return view('livewire.panel.positions.index', [
            'positions' => WorkspaceScope::apply(Position::query())->withCount('contacts')->orderByDesc('is_active')->orderBy('name')->get(),
            'canManage' => WorkspaceScope::serviceWorkspaces() !== [],
        ])->title(__('Positions'));
    }
}
