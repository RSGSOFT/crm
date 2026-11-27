<?php

declare(strict_types=1);

namespace App\Livewire\Panel\Clients;

use App\Enums\ConversationSource;
use App\Models\Company;
use App\Models\CompanyLocation;
use App\Models\Conversation;
use App\Panel\WorkspaceScope;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A new client or an existing one: the company, its shops or branches, and
 * (read-only) the chats linked to it. Only those who manage the workspace get here.
 */
#[Layout('layouts.panel')]
class Form extends Component
{
    private const int MAX_LOCATIONS = 200;

    /** Empty while a new client is being created. */
    #[Locked]
    public ?int $companyId = null;

    /** The workspace of a new client; asked only when the person manages more than one. */
    public string $workspace = '';

    public string $name = '';

    public string $legalName = '';

    public string $inn = '';

    public string $description = '';

    public string $phone = '';

    public string $notes = '';

    /** @var list<array{id: ?int, name: string, address: string}> */
    public array $locations = [];

    public function mount(?string $company = null): void
    {
        if ($company === null) {
            $workspaces = WorkspaceScope::teachableWorkspaces();

            abort_if($workspaces === [], 403);

            $this->workspace = (string) array_key_first($workspaces);

            return;
        }

        // The address carries the uuid; a client of another workspace does not exist for this person.
        $record = WorkspaceScope::apply(Company::query())->where('uuid', $company)->firstOrFail();

        abort_unless(WorkspaceScope::canTeach($record->workspace_id), 403);

        $this->companyId = $record->id;
        $this->name = (string) $record->name;
        $this->phone = (string) $record->phone;
        $this->legalName = (string) $record->legal_name;
        $this->inn = (string) $record->inn;
        $this->description = (string) $record->description;
        $this->notes = (string) $record->notes;
        $this->locations = $record->locations()->orderBy('id')->get()
            ->map(fn (CompanyLocation $location): array => ['id' => $location->id, 'name' => (string) $location->name, 'address' => (string) $location->address])
            ->all();
    }

    public function addLocation(): void
    {
        $this->authorizeChange();

        if (count($this->locations) < self::MAX_LOCATIONS) {
            $this->locations[] = ['id' => null, 'name' => '', 'address' => ''];
        }
    }

    /**
     * Takes a row off the form. The location itself is deleted when the form is saved.
     */
    public function removeLocation(int $index): void
    {
        $this->authorizeChange();

        unset($this->locations[$index]);
        $this->locations = array_values($this->locations);
        $this->resetErrorBag();
    }

    public function save(): void
    {
        $company = $this->authorizeChange();

        // A workspace the person may not manage is refused even if its id is posted by hand.
        $workspaceId = $company?->workspace_id ?? (ctype_digit($this->workspace) ? (int) $this->workspace : 0);

        abort_unless(WorkspaceScope::canTeach($workspaceId), 403);

        $this->name = trim($this->name);
        $this->phone = trim($this->phone);
        $this->legalName = trim($this->legalName);
        $this->inn = trim($this->inn);
        $this->description = trim($this->description);
        $this->notes = trim($this->notes);
        $this->locations = array_values(array_map(fn (mixed $row): array => [
            'id' => is_array($row) && is_numeric($row['id'] ?? null) ? (int) $row['id'] : null,
            'name' => is_array($row) && is_scalar($row['name'] ?? null) ? trim((string) $row['name']) : '',
            'address' => is_array($row) && is_scalar($row['address'] ?? null) ? trim((string) $row['address']) : '',
        ], $this->locations));

        $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:32'],
            'legalName' => ['nullable', 'string', 'max:255'],
            'inn' => ['nullable', 'regex:/^[0-9]{9,14}$/'],
            'description' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'locations' => ['array', 'max:'.self::MAX_LOCATIONS],
            'locations.*.name' => ['required', 'string', 'max:255'],
            'locations.*.address' => ['nullable', 'string', 'max:255'],
        ], [
            'required' => __('This field is required.'),
            'max' => __('At most :max characters.'),
            'inn.regex' => __('The INN is 9 to 14 digits.'),
            'locations.max' => __('Too many locations.'),
        ]);

        // A location is changed only if it belongs to this very client.
        $own = $company === null ? [] : $company->locations()->pluck('id')->all();
        $kept = array_values(array_filter(array_column($this->locations, 'id'), fn (?int $id): bool => $id !== null));

        abort_unless(array_diff($kept, $own) === [] && count($kept) === count(array_unique($kept)), 403);

        DB::transaction(function () use ($company, $workspaceId, $kept): void {
            $fields = [
                'name' => $this->name,
                'phone' => $this->phone === '' ? null : $this->phone,
                'legal_name' => $this->legalName === '' ? null : $this->legalName,
                'inn' => $this->inn === '' ? null : $this->inn,
                'description' => $this->description === '' ? null : $this->description,
                'notes' => $this->notes === '' ? null : $this->notes,
            ];

            if ($company === null) {
                $company = Company::create($fields + ['workspace_id' => $workspaceId]);
            } else {
                $company->update($fields);
                $company->locations()->whereNotIn('id', $kept)->delete();
            }

            foreach ($this->locations as $row) {
                $location = ['name' => $row['name'], 'address' => $row['address'] === '' ? null : $row['address']];

                if ($row['id'] === null) {
                    $company->locations()->create($location + ['workspace_id' => $company->workspace_id]);
                } else {
                    $company->locations()->whereKey($row['id'])->update($location);
                }
            }
        });

        session()->flash('notice', __('Saved'));

        $this->redirectRoute('panel.clients.index');
    }

    public function render(): View
    {
        $company = $this->company();

        return view('livewire.panel.clients.form', [
            'company' => $company,
            'workspaces' => $company === null ? WorkspaceScope::teachableWorkspaces() : [],
            'chats' => $company === null ? collect() : WorkspaceScope::apply(Conversation::query())
                ->where('company_id', $company->id)
                ->where('source', ConversationSource::Live)
                ->with('contact')
                ->orderByDesc('last_message_at')
                ->get(),
        ])->title($company === null ? __('New client') : __('Clients'));
    }

    /**
     * The client being edited (none while creating), only for those who manage its workspace.
     */
    private function authorizeChange(): ?Company
    {
        $company = $this->company();

        if ($company === null) {
            abort_if(WorkspaceScope::teachableWorkspaces() === [], 403);
        } else {
            abort_unless(WorkspaceScope::canTeach($company->workspace_id), 403);
        }

        return $company;
    }

    private function company(): ?Company
    {
        return $this->companyId === null ? null : WorkspaceScope::apply(Company::query())->findOrFail($this->companyId);
    }
}
