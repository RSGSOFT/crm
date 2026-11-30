<?php

declare(strict_types=1);

namespace App\Livewire\Panel\Clients;

use App\Enums\CompanyType;
use App\Enums\ConversationSource;
use App\Models\Company;
use App\Models\CompanyLocation;
use App\Models\CompanyProduct;
use App\Models\Conversation;
use App\Models\Product;
use App\Models\Profile;
use App\Panel\BriefOutline;
use App\Panel\WorkspaceScope;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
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

    private const int MAX_PRODUCTS = 300;

    /** Empty while a new client is being created. */
    #[Locked]
    public ?int $companyId = null;

    /** The workspace of a new client; asked only when the person manages more than one. */
    public string $workspace = '';

    public string $name = '';

    /** Client, partner, supplier or distributor. */
    public string $type = 'client';

    public string $legalName = '';

    public string $inn = '';

    public string $description = '';

    public string $phone = '';

    public string $notes = '';

    /** The client explained for the model. */
    public string $brief = '';

    /** The sorting agent creates tickets in this client's chats by itself. Off: tickets only by hand. */
    public bool $autoTickets = false;

    /** Every picture this client sends is read by the model; an AnyDesk window gives its ID. */
    public bool $readImages = false;

    /** @var list<array{id: ?int, name: string, address: string}> */
    public array $locations = [];

    /**
     * What the client has. "location" is the position of a row in $locations, or empty for the client as a whole.
     *
     * @var list<array{product: string, quantity: string, location: string}>
     */
    public array $products = [];

    public function mount(?string $company = null): void
    {
        if ($company === null) {
            $workspaces = WorkspaceScope::serviceWorkspaces();

            abort_if($workspaces === [], 403);

            $this->workspace = (string) array_key_first($workspaces);

            return;
        }

        // The address carries the uuid; a client of another workspace does not exist for this person.
        $record = WorkspaceScope::apply(Company::query())->where('uuid', $company)->firstOrFail();

        abort_unless(WorkspaceScope::canManageService($record->workspace_id), 403);

        $this->companyId = $record->id;
        $this->name = (string) $record->name;
        $this->type = $record->type->value;
        $this->phone = (string) $record->phone;
        $this->legalName = (string) $record->legal_name;
        $this->inn = (string) $record->inn;
        $this->description = (string) $record->description;
        $this->notes = (string) $record->notes;
        $this->brief = Profile::briefOf(Profile::COMPANY, $record->id);
        $this->autoTickets = (bool) $record->auto_tickets;
        $this->readImages = (bool) $record->read_images;
        $this->locations = $record->locations()->orderBy('id')->get()
            ->map(fn (CompanyLocation $location): array => ['id' => $location->id, 'name' => (string) $location->name, 'address' => (string) $location->address])
            ->all();

        $positions = array_flip(array_column($this->locations, 'id'));

        $this->products = $record->products()->orderBy('id')->get()
            ->map(fn (CompanyProduct $holding): array => [
                'product' => (string) $holding->product_id,
                'quantity' => (string) $holding->quantity,
                'location' => isset($positions[$holding->company_location_id]) ? (string) $positions[$holding->company_location_id] : '',
            ])
            ->all();
    }

    /**
     * Puts the headings into an empty description, so the admin only fills them in.
     */
    public function insertOutline(): void
    {
        $this->authorizeChange();

        if (trim($this->brief) === '') {
            $this->brief = BriefOutline::client();
        }
    }

    public function addProduct(): void
    {
        $this->authorizeChange();

        if (count($this->products) < self::MAX_PRODUCTS) {
            $this->products[] = ['product' => '', 'quantity' => '1', 'location' => ''];
        }
    }

    public function removeProduct(int $index): void
    {
        $this->authorizeChange();

        unset($this->products[$index]);
        $this->products = array_values($this->products);
        $this->resetErrorBag();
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

        // Products pointed to shops by position: the removed shop is cleared, later ones move up.
        $this->products = array_map(function (mixed $row) use ($index): mixed {
            if (is_array($row) && is_numeric($row['location'] ?? null)) {
                $position = (int) $row['location'];
                $row['location'] = $position === $index ? '' : (string) ($position > $index ? $position - 1 : $position);
            }

            return $row;
        }, $this->products);

        $this->resetErrorBag();
    }

    public function save(): void
    {
        $company = $this->authorizeChange();

        // A workspace the person may not manage is refused even if its id is posted by hand.
        $workspaceId = $company?->workspace_id ?? (ctype_digit($this->workspace) ? (int) $this->workspace : 0);

        abort_unless(WorkspaceScope::canManageService($workspaceId), 403);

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

        $this->products = array_values(array_map(fn (mixed $row): array => [
            'product' => is_array($row) && is_scalar($row['product'] ?? null) ? trim((string) $row['product']) : '',
            'quantity' => is_array($row) && is_scalar($row['quantity'] ?? null) ? trim((string) $row['quantity']) : '',
            'location' => is_array($row) && is_scalar($row['location'] ?? null) ? trim((string) $row['location']) : '',
        ], $this->products));

        $catalogue = $this->catalogue($workspaceId);

        $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', Rule::enum(CompanyType::class)],
            'phone' => ['nullable', 'string', 'max:32'],
            'legalName' => ['nullable', 'string', 'max:255'],
            'inn' => ['nullable', 'regex:/^[0-9]{9,14}$/'],
            'description' => ['nullable', 'string', 'max:5000'],
            'notes' => ['nullable', 'string', 'max:5000'],
            'brief' => ['nullable', 'string', 'max:'.Profile::BRIEF_LENGTH],
            'locations' => ['array', 'max:'.self::MAX_LOCATIONS],
            'locations.*.name' => ['required', 'string', 'max:255'],
            'locations.*.address' => ['nullable', 'string', 'max:255'],
            'products' => ['array', 'max:'.self::MAX_PRODUCTS],
            // A product of another workspace is refused even if its id is posted by hand.
            'products.*.product' => ['required', Rule::in(array_map('strval', array_keys($catalogue)))],
            'products.*.quantity' => ['required', 'integer', 'min:1', 'max:100000'],
            'products.*.location' => ['nullable', Rule::in(array_map('strval', array_keys($this->locations)))],
        ], [
            'products.*.product.in' => __('Choose a product from the list.'),
            'products.*.quantity.integer' => __('A whole number from 1.'),
            'products.*.quantity.min' => __('A whole number from 1.'),
            'products.*.quantity.max' => __('A whole number from 1.'),
            'products.*.location.in' => __('Choose one of the listed values.'),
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
                'type' => $this->type,
                'phone' => $this->phone === '' ? null : $this->phone,
                'legal_name' => $this->legalName === '' ? null : $this->legalName,
                'inn' => $this->inn === '' ? null : $this->inn,
                'description' => $this->description === '' ? null : $this->description,
                'notes' => $this->notes === '' ? null : $this->notes,
                // Tickets by themselves are only for clients.
                'auto_tickets' => $this->autoTickets && $this->type === CompanyType::Client->value,
                'read_images' => $this->readImages,
            ];

            // Switched on now: what was written before stays as it is, the agent starts from the next message.
            $switchedOn = $fields['auto_tickets'] && ! $company?->auto_tickets;

            if ($company === null) {
                $company = Company::create($fields + ['workspace_id' => $workspaceId]);
            } else {
                $company->update($fields);
                $company->locations()->whereNotIn('id', $kept)->delete();
            }

            if ($switchedOn) {
                foreach ($company->conversations()->get() as $chat) {
                    $chat->update(['sorted_until_message_id' => $chat->messages()->max('id')]);
                }
            }

            Profile::writeBrief(Profile::COMPANY, $company->id, $company->workspace_id, $this->brief);

            $locationIds = [];

            foreach ($this->locations as $position => $row) {
                $location = ['name' => $row['name'], 'address' => $row['address'] === '' ? null : $row['address']];

                if ($row['id'] === null) {
                    $locationIds[$position] = $company->locations()->create($location + ['workspace_id' => $company->workspace_id])->id;
                } else {
                    $company->locations()->whereKey($row['id'])->update($location);
                    $locationIds[$position] = $row['id'];
                }
            }

            // The list of products is small and has no history of its own: it is written anew.
            $company->products()->delete();

            foreach ($this->products as $row) {
                $company->products()->create([
                    'workspace_id' => $company->workspace_id,
                    'product_id' => (int) $row['product'],
                    'quantity' => (int) $row['quantity'],
                    'company_location_id' => $row['location'] === '' ? null : ($locationIds[(int) $row['location']] ?? null),
                ]);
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
            'workspaces' => $company === null ? WorkspaceScope::serviceWorkspaces() : [],
            'types' => CompanyType::options(),
            'catalogue' => $this->catalogue($company?->workspace_id ?? (ctype_digit($this->workspace) ? (int) $this->workspace : 0)),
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
            abort_if(WorkspaceScope::serviceWorkspaces() === [], 403);
        } else {
            abort_unless(WorkspaceScope::canManageService($company->workspace_id), 403);
        }

        return $company;
    }

    /**
     * Products that can be chosen: the active ones of the workspace, and those this client already has.
     *
     * @return array<int, string>
     */
    private function catalogue(int $workspaceId): array
    {
        // A switched-off product can stay with a client who has it, but cannot be given to anyone anew.
        $chosen = $this->companyId === null ? [] : CompanyProduct::where('company_id', $this->companyId)->pluck('product_id')->all();

        return WorkspaceScope::apply(Product::query())
            ->where('workspace_id', $workspaceId)
            ->where(fn ($query) => $query->where('is_active', true)->orWhereIn('id', $chosen))
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (Product $product): array => [$product->id => $product->fullName()])
            ->all();
    }

    private function company(): ?Company
    {
        return $this->companyId === null ? null : WorkspaceScope::apply(Company::query())->findOrFail($this->companyId);
    }
}
