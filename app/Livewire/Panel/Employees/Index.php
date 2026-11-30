<?php

declare(strict_types=1);

namespace App\Livewire\Panel\Employees;

use App\Enums\ContactKind;
use App\Enums\WorkspaceRole;
use App\Models\Contact;
use App\Models\Position;
use App\Models\Profile;
use App\Models\User;
use App\Panel\WorkspaceScope;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Our employees: the people in Telegram marked as our staff, their access to the panel
 * and what is written about them.
 */
#[Layout('layouts.panel')]
class Index extends Component
{
    public ?string $notice = null;

    /** The employee whose access window is open, or null. */
    #[Locked]
    public ?int $accessFor = null;

    public string $accessEmail = '';

    public string $accessRole = 'operator';

    public string $accessPassword = '';

    public function mount(): void
    {
        abort_unless(WorkspaceScope::seesStaffScreens(), 403);
    }

    /**
     * Sets the position of an employee straight from the list; an empty value clears it.
     */
    public function setPosition(int $contactId, string $positionId): void
    {
        abort_unless(WorkspaceScope::seesStaffScreens(), 403);

        $employee = WorkspaceScope::apply(Contact::query())->whereIn('kind', ContactKind::ours())->findOrFail($contactId);

        abort_unless($this->mayChange($employee), 403);

        // A position of another workspace, or one switched off, is refused even if the id is posted by hand.
        $position = $positionId === '' ? null : Position::where('workspace_id', $employee->workspace_id)->where('is_active', true)->findOrFail((int) $positionId);

        $employee->update(['position_id' => $position?->id]);

        $this->notice = __(':name: the position is saved.', ['name' => $employee->displayName()]);
    }

    /**
     * Opens the window where an admin gives an employee a login: email, role and password.
     */
    public function openAccess(int $contactId): void
    {
        $employee = $this->accessible($contactId);

        $this->accessFor = $employee->id;
        $this->accessEmail = (string) $employee->user?->email;
        $this->accessRole = $employee->user?->role($employee->workspace_id)?->value ?? WorkspaceRole::Operator->value;
        $this->accessPassword = '';
        $this->resetErrorBag();
    }

    public function closeAccess(): void
    {
        $this->reset('accessFor', 'accessEmail', 'accessPassword');
        $this->accessRole = WorkspaceRole::Operator->value;
        $this->resetErrorBag();
    }

    /**
     * Creates the login or changes it: the role always, the password when one is typed.
     */
    public function saveAccess(): void
    {
        abort_if($this->accessFor === null, 404);

        $employee = $this->accessible($this->accessFor);
        $this->accessEmail = mb_strtolower(trim($this->accessEmail));
        $linked = $employee->user;

        $this->validate([
            'accessEmail' => ['required', 'email', 'max:255'],
            'accessRole' => ['required', Rule::in(array_column(WorkspaceRole::cases(), 'value'))],
            'accessPassword' => ['nullable', 'string', 'min:8', 'max:72'],
        ], [
            'required' => __('Fill in this field.'),
            'email' => __('This is not an email address.'),
            'max' => __('At most :max characters.'),
            'min' => __('At least :min characters.'),
            'accessRole.in' => __('Choose one of the listed values.'),
        ]);

        $user = $linked ?? User::where('email', $this->accessEmail)->first();

        if ($linked === null && $user !== null && Contact::where('user_id', $user->id)->whereKeyNot($employee->id)->exists()) {
            $this->addError('accessEmail', __('This login already belongs to another employee.'));

            return;
        }

        if ($user === null && $this->accessPassword === '') {
            $this->addError('accessPassword', __('Enter a password for the new login.'));

            return;
        }

        if ($user !== null && $user->is(WorkspaceScope::user()) && $user->role($employee->workspace_id)?->value !== $this->accessRole) {
            // Nobody takes their own rights away by a slip of the hand.
            $this->addError('accessRole', __('You cannot change your own role.'));

            return;
        }

        // A person changes their own password themselves; a platform admin is not managed from here.
        if ($user !== null && $this->accessPassword !== '' && ($user->is(WorkspaceScope::user()) || $user->is_platform_admin)) {
            $this->addError('accessPassword', __('This login is not managed from here.'));

            return;
        }

        if ($user === null) {
            $user = User::create(['name' => $employee->displayName(), 'email' => $this->accessEmail, 'password' => $this->accessPassword]);
        } elseif ($this->accessPassword !== '') {
            $user->forceFill(['password' => $this->accessPassword, 'remember_token' => null])->save();
        }

        $employee->update(['user_id' => $user->id]);
        $user->workspaces()->syncWithoutDetaching([$employee->workspace_id => ['role' => $this->accessRole]]);

        $this->closeAccess();
        $this->notice = __(':name: access saved.', ['name' => $employee->displayName()]);
    }

    /**
     * One of ours whose login the person may manage: an admin only.
     */
    private function accessible(int $contactId): Contact
    {
        abort_unless(WorkspaceScope::seesStaffScreens(), 403);

        $employee = WorkspaceScope::apply(Contact::query())->whereIn('kind', ContactKind::ours())->with('user.workspaces')->findOrFail($contactId);

        abort_unless(WorkspaceScope::canTeach($employee->workspace_id), 403);

        return $employee;
    }

    /**
     * The head of service sets the positions of employees; our management is changed by an admin only.
     */
    private function mayChange(Contact $employee): bool
    {
        return $employee->isManagement()
            ? WorkspaceScope::canTeach($employee->workspace_id)
            : WorkspaceScope::canManageService($employee->workspace_id);
    }

    public function render(): View
    {
        abort_unless(WorkspaceScope::seesStaffScreens(), 403);

        $employees = WorkspaceScope::apply(Contact::query())
            ->whereIn('kind', ContactKind::ours())
            ->with(['user.workspaces', 'position'])
            ->orderBy('first_name')
            ->orderBy('id')
            ->get();

        return view('livewire.panel.employees.index', [
            'employees' => $employees,
            'positions' => WorkspaceScope::apply(Position::query())->orderBy('name')->get()->groupBy('workspace_id'),
            'accessEmployee' => $this->accessFor === null ? null : $employees->firstWhere('id', $this->accessFor),
            'roles' => collect(WorkspaceRole::cases())->mapWithKeys(fn (WorkspaceRole $role): array => [$role->value => $role->label()])->all(),
            'givesAccess' => $employees->filter(fn (Contact $employee): bool => WorkspaceScope::canTeach($employee->workspace_id))->modelKeys(),
            'changeable' => $employees->filter(fn (Contact $employee): bool => $this->mayChange($employee))->modelKeys(),
            'profiles' => Profile::where('subject_type', Profile::EMPLOYEE)->whereIn('subject_id', $employees->modelKeys())->get()->keyBy('subject_id'),
        ])->title(__('Employees'));
    }
}
