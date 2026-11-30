<?php

declare(strict_types=1);

namespace App\Livewire\Panel\Employees;

use App\Enums\ContactKind;
use App\Models\Contact;
use App\Models\Profile;
use App\Panel\WorkspaceScope;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Our employees: the people in Telegram marked as our staff, their access to the panel
 * and what is written about them.
 */
#[Layout('layouts.panel')]
class Index extends Component
{
    public function mount(): void
    {
        abort_unless(WorkspaceScope::seesStaffScreens(), 403);
    }

    public function render(): View
    {
        abort_unless(WorkspaceScope::seesStaffScreens(), 403);

        $employees = WorkspaceScope::apply(Contact::query())
            ->whereIn('kind', ContactKind::ours())
            ->with('user.workspaces')
            ->orderBy('first_name')
            ->orderBy('id')
            ->get();

        return view('livewire.panel.employees.index', [
            'employees' => $employees,
            'profiles' => Profile::where('subject_type', Profile::EMPLOYEE)->whereIn('subject_id', $employees->modelKeys())->get()->keyBy('subject_id'),
        ])->title(__('Employees'));
    }
}
