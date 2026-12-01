<?php

declare(strict_types=1);

namespace App\Livewire\Panel\Settings;

use App\Models\TicketCategory;
use App\Panel\WorkspaceScope;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Request categories: the kinds of requests the AI recognises in client chats and what it asks the client
 * before the ticket is made. Instructions for the AI only, not linked to products. Admins only.
 */
#[Layout('layouts.panel')]
class Categories extends Component
{
    public ?string $notice = null;

    public function mount(): void
    {
        $this->notice = session('notice');
    }

    /**
     * Switches a category on or off: the AI stops or starts using it; tickets keep it.
     */
    public function toggle(int $categoryId): void
    {
        $category = WorkspaceScope::apply(TicketCategory::query())->findOrFail($categoryId);

        abort_unless(WorkspaceScope::canTeach($category->workspace_id), 403);

        $category->update(['is_active' => ! $category->is_active]);
        $this->notice = __('Saved');
    }

    public function render(): View
    {
        abort_if(WorkspaceScope::teachableWorkspaces() === [], 403);

        return view('livewire.panel.settings.categories', [
            'categories' => WorkspaceScope::apply(TicketCategory::query())
                ->whereIn('workspace_id', array_keys(WorkspaceScope::teachableWorkspaces()))
                ->withCount('tickets')
                ->orderBy('sort')
                ->orderBy('id')
                ->get(),
        ])->title(__('Request categories'));
    }
}
