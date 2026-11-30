<?php

declare(strict_types=1);

namespace App\Livewire\Panel\Employees;

use App\Enums\ContactKind;
use App\Enums\WorkspaceRole;
use App\Models\Contact;
use App\Models\Position;
use App\Models\Profile;
use App\Models\User;
use App\Panel\BriefOutline;
use App\Panel\WorkspaceScope;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * The card of one employee: what a manager wrote about the person, the note the model keeps
 * from their conversations, and their access to the panel.
 *
 * The description is edited by an admin or the head of service. Access is given only by an admin:
 * whoever gives access decides who may do what.
 */
#[Layout('layouts.panel')]
class Form extends Component
{
    #[Locked]
    public int $contactId;

    public string $brief = '';

    public string $email = '';

    public string $role = 'operator';

    /** The id of the employee's position, or empty. */
    public string $position = '';

    /** A password made a moment ago; shown once and never stored in readable form. */
    public ?string $newPassword = null;

    public ?string $notice = null;

    public function mount(int $contact): void
    {
        $this->contactId = $contact;
        $employee = $this->employee();

        $this->brief = Profile::briefOf(Profile::EMPLOYEE, $employee->id);
        $this->position = (string) ($employee->position_id ?? '');
        $this->email = (string) $employee->user?->email;
        $this->role = $employee->user?->role($employee->workspace_id)?->value ?? WorkspaceRole::Operator->value;
    }

    public function insertOutline(): void
    {
        $this->manageable();

        if (trim($this->brief) === '') {
            $this->brief = BriefOutline::employee();
        }
    }

    public function save(): void
    {
        $employee = $this->manageable();

        $this->validate([
            'brief' => ['nullable', 'string', 'max:'.Profile::BRIEF_LENGTH],
            // A position of another workspace is refused even if the id is posted by hand.
            'position' => ['nullable', Rule::in(array_map('strval', array_keys($this->positions($employee))))],
        ], ['max' => __('At most :max characters.'), 'position.in' => __('Choose one of the listed values.')]);

        $employee->update(['position_id' => $this->position === '' ? null : (int) $this->position]);
        Profile::writeBrief(Profile::EMPLOYEE, $employee->id, $employee->workspace_id, $this->brief);

        $this->notice = __('Saved');
    }

    /**
     * Gives the employee a login with a role, or changes the role of the login they have.
     */
    public function saveAccess(): void
    {
        $employee = $this->accessManageable();
        $this->newPassword = null;
        $this->email = mb_strtolower(trim($this->email));

        $this->validate([
            'email' => ['required', 'email', 'max:255'],
            'role' => ['required', Rule::in(array_column(WorkspaceRole::cases(), 'value'))],
        ], [
            'required' => __('Fill in this field.'),
            'email' => __('This is not an email address.'),
            'max' => __('At most :max characters.'),
            'role.in' => __('Choose one of the listed values.'),
        ]);

        $user = $employee->user;

        if ($user === null) {
            $user = User::where('email', $this->email)->first();

            if ($user !== null && Contact::where('user_id', $user->id)->whereKeyNot($employee->id)->exists()) {
                $this->addError('email', __('This login already belongs to another employee.'));

                return;
            }

            if ($user === null) {
                $this->newPassword = Str::password(14, symbols: false);
                $user = User::create(['name' => $employee->displayName(), 'email' => $this->email, 'password' => $this->newPassword]);
            }

            $employee->update(['user_id' => $user->id]);
        } elseif ($user->is(WorkspaceScope::user()) && $user->role($employee->workspace_id)?->value !== $this->role) {
            // Nobody takes their own rights away by a slip of the hand.
            $this->addError('role', __('You cannot change your own role.'));

            return;
        }

        $user->workspaces()->syncWithoutDetaching([$employee->workspace_id => ['role' => $this->role]]);

        $this->email = $user->email;
        $this->notice = $this->newPassword === null ? __('Access saved.') : __('The login is created.');
    }

    /**
     * A new password for the employee's login, shown once.
     */
    public function resetPassword(): void
    {
        $employee = $this->accessManageable();
        $user = $employee->user;

        abort_if($user === null, 404);

        // A person changes their own password themselves; a platform admin is not managed from a card.
        if ($user->is(WorkspaceScope::user()) || $user->is_platform_admin) {
            $this->addError('email', __('This login is not managed from here.'));

            return;
        }

        $this->newPassword = Str::password(14, symbols: false);
        $user->forceFill(['password' => $this->newPassword, 'remember_token' => null])->save();
        $this->notice = __('A new password is made.');
    }

    /**
     * Takes the panel away from the employee. The login itself stays, with no rights here.
     */
    public function removeAccess(): void
    {
        $employee = $this->accessManageable();
        $user = $employee->user;

        abort_if($user === null, 404);

        if ($user->is(WorkspaceScope::user())) {
            $this->addError('email', __('You cannot switch off your own access.'));

            return;
        }

        $user->workspaces()->detach($employee->workspace_id);
        $employee->update(['user_id' => null]);

        $this->reset('email', 'newPassword');
        $this->role = WorkspaceRole::Operator->value;
        $this->notice = __('Access is switched off.');
    }

    public function render(): View
    {
        $employee = $this->employee();

        return view('livewire.panel.employees.form', [
            'employee' => $employee,
            'profile' => Profile::where('subject_type', Profile::EMPLOYEE)->where('subject_id', $employee->id)->first(),
            'canManage' => $this->mayDescribe($employee),
            'canGiveAccess' => WorkspaceScope::canTeach($employee->workspace_id),
            'currentRole' => $employee->user?->role($employee->workspace_id),
            'roles' => collect(WorkspaceRole::cases())->mapWithKeys(fn (WorkspaceRole $role): array => [$role->value => $role->label()])->all(),
            'noteTime' => (string) config('bots.employees.note_time'),
            'positions' => $this->positions($employee),
        ])->title(__('Employees'));
    }

    /**
     * One of our employees, for a person who may see employee cards; anyone else gets nothing.
     */
    private function employee(): Contact
    {
        abort_unless(WorkspaceScope::seesStaffScreens(), 403);

        $employee = WorkspaceScope::apply(Contact::query())->whereIn('kind', ContactKind::ours())->with('user.workspaces')->findOrFail($this->contactId);

        // An operator here who is a manager in another workspace still sees nothing of this one's staff.
        abort_unless(WorkspaceScope::user()?->is_platform_admin || (WorkspaceScope::user()?->role($employee->workspace_id)?->seesStaffScreens() ?? false), 403);

        return $employee;
    }

    /**
     * The positions that can be chosen for this employee: the ones in use, and the one they already have.
     *
     * @return array<int, string>
     */
    private function positions(Contact $employee): array
    {
        return Position::where('workspace_id', $employee->workspace_id)
            ->where(fn ($query) => $query->where('is_active', true)->orWhere('id', $employee->position_id))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    private function manageable(): Contact
    {
        $employee = $this->employee();

        abort_unless($this->mayDescribe($employee), 403);

        return $employee;
    }

    /**
     * The head of service describes employees; our management is described by an admin only.
     */
    private function mayDescribe(Contact $employee): bool
    {
        return $employee->isManagement()
            ? WorkspaceScope::canTeach($employee->workspace_id)
            : WorkspaceScope::canManageService($employee->workspace_id);
    }

    private function accessManageable(): Contact
    {
        $employee = $this->employee();

        abort_unless(WorkspaceScope::canTeach($employee->workspace_id), 403);

        return $employee;
    }
}
