<?php

declare(strict_types=1);

namespace App\Livewire\Panel\Positions;

use App\Crm\PositionAdvisor;
use App\Crm\RoleAccess;
use App\Enums\WorkspaceRole;
use App\Models\Position;
use App\Panel\BriefOutline;
use App\Panel\WorkspaceScope;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One position: its name, the description for the model, whether tickets go to such people,
 * and what the model proposes for the description when asked.
 */
#[Layout('layouts.panel')]
class Form extends Component
{
    /** Null while a new position is being made. */
    #[Locked]
    public ?int $positionId = null;

    public string $name = '';

    public string $description = '';

    public bool $takesTickets = false;

    public bool $doesAccounting = false;

    /** admin, ceo, head, operator, or empty: what a login with this role opens in the panel. */
    public string $access = '';

    public bool $isActive = true;

    public ?string $notice = null;

    public function mount(?int $position = null): void
    {
        $this->positionId = $position;
        $record = $this->position();

        if ($record === null) {
            abort_if($this->workspaceId() === null, 403);

            return;
        }

        $this->name = (string) $record->name;
        $this->description = (string) $record->description;
        $this->takesTickets = (bool) $record->takes_tickets;
        $this->doesAccounting = (bool) $record->does_accounting;
        $this->access = (string) $record->access?->value;
        $this->isActive = (bool) $record->is_active;
    }

    public function save(): void
    {
        $record = $this->position();
        $workspaceId = $record?->workspace_id ?? $this->workspaceId();

        abort_unless(WorkspaceScope::canManageService($workspaceId), 403);

        $this->name = trim((string) preg_replace('/\s+/u', ' ', $this->name));
        $this->description = trim($this->description);

        $this->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('positions', 'name')->where('workspace_id', $workspaceId)->ignore($record?->id)],
            'description' => ['nullable', 'string', 'max:'.Position::DESCRIPTION_LENGTH],
            'access' => ['nullable', Rule::enum(WorkspaceRole::class)],
        ], [
            'access.enum' => __('Choose one of the listed values.'),
            'required' => __('This field is required.'),
            'max' => __('At most :max characters.'),
            'name.unique' => __('A role with this name already exists.'),
        ]);

        // What a role opens in the panel decides who may do what: an admin sets it, and not against themselves.
        if ($this->access !== (string) $record?->access?->value) {
            if (! WorkspaceScope::canTeach($workspaceId)) {
                $this->addError('access', __('Only an admin sets what a role opens in the CRM.'));

                return;
            }

            if ($record !== null && $record->contacts()->where('user_id', WorkspaceScope::user()?->id)->exists()) {
                $this->addError('access', __('You cannot change your own access.'));

                return;
            }
        }

        $fields = [
            'name' => $this->name,
            'access' => $this->access === '' ? null : $this->access,
            'description' => $this->description === '' ? null : $this->description,
            'takes_tickets' => $this->takesTickets,
            'does_accounting' => $this->doesAccounting,
            'is_active' => $this->isActive,
        ];

        $record === null ? Position::create($fields + ['workspace_id' => $workspaceId]) : $record->update($fields);

        // Everyone who has this role and a login now opens what the role says.
        foreach ($record?->contacts()->whereNotNull('user_id')->with('user.workspaces')->get() ?? [] as $employee) {
            RoleAccess::apply($employee);
        }

        session()->flash('notice', __('Saved'));

        $this->redirectRoute('panel.positions.index');
    }

    /**
     * Puts the headings of a sample description into an empty field, so the person only fills them in.
     */
    public function insertOutline(): void
    {
        $record = $this->position();

        abort_unless(WorkspaceScope::canManageService($record?->workspace_id ?? $this->workspaceId()), 403);

        if (trim($this->description) === '') {
            $this->description = BriefOutline::position();
        }
    }

    /**
     * One paid call: the model reads what is written and proposes a description. Nothing is changed by it.
     */
    public function askClaude(PositionAdvisor $advisor): void
    {
        $record = $this->manageable();

        // The model reads what is on the screen now, not only what was saved last time.
        $this->notice = $advisor->propose($record, $this->description) === null ? __('Claude did not answer. Try again in a minute.') : null;
    }

    /**
     * Puts the proposal into the description field; it is saved only when the person presses Save.
     */
    public function useProposal(): void
    {
        $record = $this->manageable();

        if (filled($record->proposal)) {
            $this->description = (string) $record->proposal;
            $this->notice = __('The text is in the description field. Check it and press Save.');
        }
    }

    public function render(): View
    {
        $record = $this->position();

        return view('livewire.panel.positions.form', [
            'position' => $record,
            'canManage' => WorkspaceScope::canManageService($record?->workspace_id ?? $this->workspaceId()),
            'canSetAccess' => WorkspaceScope::canTeach($record?->workspace_id ?? $this->workspaceId()),
            'levels' => collect(WorkspaceRole::cases())->mapWithKeys(fn (WorkspaceRole $level): array => [$level->value => $level->accessLabel()])->all(),
        ])->title(__('Roles'));
    }

    /**
     * The workspace a new position goes to: the first one the person manages.
     */
    private function workspaceId(): ?int
    {
        return array_key_first(WorkspaceScope::serviceWorkspaces());
    }

    /**
     * The position being edited, for a person who may see our staff; null while a new one is made.
     */
    private function position(): ?Position
    {
        abort_unless(WorkspaceScope::seesStaffScreens(), 403);

        return $this->positionId === null ? null : WorkspaceScope::apply(Position::query())->findOrFail($this->positionId);
    }

    private function manageable(): Position
    {
        $record = $this->position();

        abort_if($record === null, 404);
        abort_unless(WorkspaceScope::canManageService($record->workspace_id), 403);

        return $record;
    }
}
