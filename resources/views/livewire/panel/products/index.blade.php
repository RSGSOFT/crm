<div class="space-y-4">
    @if ($notice)
        <x-ui.notice>{{ $notice }}</x-ui.notice>
    @endif

    <x-ui.toolbar>
        <x-ui.input type="search" :block="false" class="w-full sm:w-64" wire:model.live.debounce.400ms="search"
                    placeholder="{{ __('Search by name or model') }}" aria-label="{{ __('Search by name or model') }}" />

        <x-ui.select :block="false" wire:model.live="category" aria-label="{{ __('Category') }}">
            <option value="">{{ __('Any category') }}</option>
            @foreach ($categories as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
        </x-ui.select>

        @if ($canManage)
            <x-ui.button variant="primary" wire:click="add">{{ __('Add a product') }}</x-ui.button>
        @endif
    </x-ui.toolbar>

    @if ($editing !== null)
        <x-ui.card :title="$editing === 0 ? __('New product') : __('Edit the product')">
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-3">
                <x-ui.field :label="__('Name')" for="product-name" error="name" required>
                    <x-ui.input id="product-name" wire:model="name" maxlength="255" error="name" />
                </x-ui.field>

                <x-ui.field :label="__('Category')" for="product-category" error="editCategory" required>
                    <x-ui.select id="product-category" wire:model="editCategory" error="editCategory">
                        @foreach ($categories as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </x-ui.select>
                </x-ui.field>

                <x-ui.field :label="__('Model')" for="product-model" error="model">
                    <x-ui.input id="product-model" wire:model="model" maxlength="255" error="model" />
                </x-ui.field>

                <x-ui.field :label="__('Description')" for="product-description" error="description" class="sm:col-span-3"
                            :hint="__('What it is and what it is used for, in a few lines.')">
                    <x-ui.textarea id="product-description" wire:model="description" maxlength="5000" error="description" />
                </x-ui.field>

                <x-ui.checkbox wire:model="isActive" :label="__('We sell or service it now')"
                               :description="__('Switched off: it stays with the clients who have it, but cannot be chosen for new ones.')" />
            </div>

            <x-slot:footer>
                <x-ui.button variant="primary" wire:click="save">{{ __('Save') }}</x-ui.button>
                <x-ui.button wire:click="cancel">{{ __('Cancel') }}</x-ui.button>
            </x-slot:footer>
        </x-ui.card>
    @endif

    <x-ui.table :label="__('Products')">
        <x-slot:head>
            <x-ui.table.th>{{ __('Name') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Category') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Model') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Clients have it') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Knowledge') }}</x-ui.table.th>
            <x-ui.table.th></x-ui.table.th>
        </x-slot:head>

        @forelse ($products as $product)
            <x-ui.table.row wire:key="product-{{ $product->id }}">
                <x-ui.table.td class="font-medium break-words">
                    {{ $product->name }}
                    @unless ($product->is_active)
                        <x-ui.badge>{{ __('Switched off') }}</x-ui.badge>
                    @endunless
                    @if (filled($product->description))
                        <div class="max-w-xl text-xs font-normal text-muted">{{ \Illuminate\Support\Str::limit($product->description, 120) }}</div>
                    @endif
                </x-ui.table.td>
                <x-ui.table.td>{{ $product->category->label() }}</x-ui.table.td>
                <x-ui.table.td>{{ $product->model ?? '—' }}</x-ui.table.td>
                <x-ui.table.td>{{ $product->holdings_count }}</x-ui.table.td>
                <x-ui.table.td>{{ $product->documents_count }}</x-ui.table.td>
                <x-ui.table.td actions>
                    @if (\App\Panel\WorkspaceScope::canManageService($product->workspace_id))
                        <x-ui.button size="sm" wire:click="edit({{ $product->id }})">{{ __('Edit') }}</x-ui.button>
                    @endif
                </x-ui.table.td>
            </x-ui.table.row>
        @empty
            <x-ui.table.empty colspan="6">{{ __('No products yet. Add what you sell and service: scales, scanners, cash registers, printers, software.') }}</x-ui.table.empty>
        @endforelse
    </x-ui.table>

    <x-ui.pagination :paginator="$products" />
</div>
