<?php

declare(strict_types=1);

namespace App\Livewire\Panel\Products;

use App\Enums\ProductCategory;
use App\Models\Product;
use App\Panel\WorkspaceScope;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The catalogue: what we sell and service. Everyone in the workspace reads it;
 * an admin adds and changes products. Clients' products and knowledge documents
 * point to it, so a product is switched off, never deleted.
 */
#[Layout('layouts.panel')]
class Index extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $category = '';

    /** 0 while a new product is being added, an id while one is edited, null when the form is closed. */
    public ?int $editing = null;

    public string $name = '';

    public string $editCategory = 'other';

    public string $model = '';

    public string $description = '';

    public bool $isActive = true;

    public ?string $notice = null;

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'category'], true)) {
            $this->resetPage();
        }
    }

    public function add(): void
    {
        abort_if($this->workspaceId() === null, 403);

        $this->editing = 0;
        $this->name = '';
        $this->editCategory = ProductCategory::Other->value;
        $this->model = '';
        $this->description = '';
        $this->isActive = true;
        $this->resetErrorBag();
    }

    public function edit(int $productId): void
    {
        $product = $this->product($productId);

        $this->editing = $product->id;
        $this->name = (string) $product->name;
        $this->editCategory = $product->category->value;
        $this->model = (string) $product->model;
        $this->description = (string) $product->description;
        $this->isActive = (bool) $product->is_active;
        $this->resetErrorBag();
    }

    public function cancel(): void
    {
        $this->editing = null;
        $this->resetErrorBag();
    }

    public function save(): void
    {
        $product = $this->editing === 0 ? null : $this->product((int) $this->editing);
        $workspaceId = $product?->workspace_id ?? $this->workspaceId();

        abort_unless(WorkspaceScope::canManageService($workspaceId), 403);

        $this->name = trim((string) preg_replace('/\s+/u', ' ', $this->name));
        $this->model = trim($this->model);
        $this->description = trim($this->description);

        $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'editCategory' => ['required', Rule::enum(ProductCategory::class)],
            'model' => ['nullable', 'string', 'max:255'],
            'description' => ['nullable', 'string', 'max:5000'],
        ], [
            'required' => __('This field is required.'),
            'max' => __('At most :max characters.'),
            'editCategory.enum' => __('Choose one of the listed values.'),
        ]);

        $fields = [
            'name' => $this->name,
            'category' => $this->editCategory,
            'model' => $this->model === '' ? null : $this->model,
            'description' => $this->description === '' ? null : $this->description,
            'is_active' => $this->isActive,
        ];

        $product === null ? Product::create($fields + ['workspace_id' => $workspaceId]) : $product->update($fields);

        $this->editing = null;
        $this->notice = __('Saved');
    }

    public function render(): View
    {
        $products = WorkspaceScope::apply(Product::query())
            ->withCount(['holdings', 'documents'])
            ->when(ProductCategory::tryFrom($this->category) !== null, fn (Builder $query) => $query->where('category', $this->category))
            ->when(trim($this->search) !== '', function (Builder $query): void {
                $like = '%'.addcslashes(trim($this->search), '%_\\').'%';
                $query->where(fn (Builder $either) => $either->where('name', 'like', $like)->orWhere('model', 'like', $like));
            })
            ->orderByDesc('is_active')
            ->orderBy('name')
            ->paginate(50);

        return view('livewire.panel.products.index', [
            'products' => $products,
            'categories' => ProductCategory::options(),
            'canManage' => $this->workspaceId() !== null,
        ])->title(__('Products'));
    }

    /**
     * The workspace new products go to: the first one the person manages.
     */
    private function workspaceId(): ?int
    {
        return array_key_first(WorkspaceScope::serviceWorkspaces());
    }

    /**
     * A product the person may change; anything else does not exist for them.
     */
    private function product(int $productId): Product
    {
        $product = WorkspaceScope::apply(Product::query())->findOrFail($productId);

        abort_unless(WorkspaceScope::canManageService($product->workspace_id), 403);

        return $product;
    }
}
