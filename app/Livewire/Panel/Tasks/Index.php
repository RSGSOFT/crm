<?php

declare(strict_types=1);

namespace App\Livewire\Panel\Tasks;

use App\Models\Task;
use App\Panel\WorkspaceScope;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The tasks of the accounting group: what colleagues asked of the accountant and how long it waits.
 * Read only: a task is closed by the accountant, in the group.
 */
#[Layout('layouts.panel')]
class Index extends Component
{
    use WithPagination;

    #[Url]
    public string $status = Task::OPEN;

    public function updatedStatus(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        abort_unless(WorkspaceScope::seesStaffScreens(), 403);

        $status = in_array($this->status, [Task::OPEN, Task::DONE], true) ? $this->status : '';

        return view('livewire.panel.tasks.index', [
            'tasks' => WorkspaceScope::apply(Task::query())
                ->when($status !== '', fn ($query) => $query->where('status', $status))
                ->with(['company', 'requestedBy', 'doneBy', 'conversation'])
                ->orderByDesc('id')
                ->paginate(30),
            'statuses' => ['' => __('All'), Task::OPEN => __('Open'), Task::DONE => __('Done')],
            'timezone' => (string) config('bots.timezone'),
        ])->title(__('Tasks'));
    }
}
