<?php

declare(strict_types=1);

namespace App\Livewire\Panel\Settings;

use App\Enums\TicketKind;
use App\Models\TicketCategory;
use App\Panel\WorkspaceScope;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One request category: its name, whether it is a problem or an order, how the AI recognises it,
 * and what the AI asks the client until it is known.
 */
#[Layout('layouts.panel')]
class CategoryForm extends Component
{
    /** Null while a new category is being made. */
    #[Locked]
    public ?int $categoryId = null;

    public string $name = '';

    public string $kind = '';

    public string $recognise = '';

    public string $clarify = '';

    public string $sort = '0';

    public bool $isActive = true;

    public function mount(?int $category = null): void
    {
        $this->categoryId = $category;
        $record = $this->category();

        if ($record === null) {
            abort_if($this->workspaceId() === null, 403);
            $this->sort = (string) ((int) WorkspaceScope::apply(TicketCategory::query())->max('sort') + 10);

            return;
        }

        $this->name = (string) $record->name;
        $this->kind = (string) $record->kind?->value;
        $this->recognise = (string) $record->recognise;
        $this->clarify = (string) $record->clarify;
        $this->sort = (string) $record->sort;
        $this->isActive = (bool) $record->is_active;
    }

    public function save(): void
    {
        $record = $this->category();
        $workspaceId = $record?->workspace_id ?? $this->workspaceId();

        abort_unless(WorkspaceScope::canTeach($workspaceId), 403);

        $this->name = trim((string) preg_replace('/\s+/u', ' ', $this->name));
        $this->recognise = trim($this->recognise);
        $this->clarify = trim($this->clarify);

        $this->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('ticket_categories', 'name')->where('workspace_id', $workspaceId)->ignore($record?->id)],
            'kind' => ['nullable', Rule::enum(TicketKind::class)],
            'recognise' => ['nullable', 'string', 'max:'.TicketCategory::TEXT_LENGTH],
            'clarify' => ['nullable', 'string', 'max:'.TicketCategory::TEXT_LENGTH],
            'sort' => ['required', 'integer', 'min:0', 'max:65000'],
        ], [
            'required' => __('This field is required.'),
            'max' => __('At most :max characters.'),
            'kind.enum' => __('Choose one of the listed values.'),
            'sort.integer' => __('Enter a whole number.'),
            'sort.min' => __('Enter a whole number.'),
            'sort.max' => __('Enter a whole number.'),
            'name.unique' => __('A category with this name already exists.'),
        ]);

        $fields = [
            'name' => $this->name,
            'kind' => $this->kind === '' ? null : $this->kind,
            'recognise' => $this->recognise === '' ? null : $this->recognise,
            'clarify' => $this->clarify === '' ? null : $this->clarify,
            'sort' => (int) $this->sort,
            'is_active' => $this->isActive,
        ];

        $record === null ? TicketCategory::create($fields + ['workspace_id' => $workspaceId]) : $record->update($fields);

        session()->flash('notice', __('Saved'));

        $this->redirectRoute('panel.settings.categories');
    }

    public function render(): View
    {
        return view('livewire.panel.settings.category-form', [
            'category' => $this->category(),
            'kinds' => collect(TicketKind::cases())->mapWithKeys(fn (TicketKind $kind): array => [$kind->value => $kind->label()])->all(),
        ])->title(__('Request categories'));
    }

    /**
     * The workspace a new category goes to: the first one the person teaches.
     */
    private function workspaceId(): ?int
    {
        return array_key_first(WorkspaceScope::teachableWorkspaces());
    }

    /**
     * The category being edited; null while a new one is made. Admins only.
     */
    private function category(): ?TicketCategory
    {
        abort_if(WorkspaceScope::teachableWorkspaces() === [], 403);

        if ($this->categoryId === null) {
            return null;
        }

        $record = WorkspaceScope::apply(TicketCategory::query())->findOrFail($this->categoryId);

        abort_unless(WorkspaceScope::canTeach($record->workspace_id), 403);

        return $record;
    }
}
