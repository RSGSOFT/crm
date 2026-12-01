<div class="space-y-4">
    @if ($notice)
        <x-ui.notice>{{ $notice }}</x-ui.notice>
    @endif

    <x-ui.notice kind="info">{{ __('A category tells the AI how to recognise a kind of request in a client chat and what it must ask the client before it makes the ticket: brand, type, quantity, payment, delivery. It is only an instruction for the AI and is not linked to products. Add the categories you are missing.') }}</x-ui.notice>

    <x-ui.toolbar>
        <x-ui.button variant="primary" :href="route('panel.settings.categories.create')">{{ __('Add a category') }}</x-ui.button>
    </x-ui.toolbar>

    <x-ui.table :label="__('Request categories')">
        <x-slot:head>
            <x-ui.table.th>{{ __('Category') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Kind') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('What the bot asks') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Tickets') }}</x-ui.table.th>
            <x-ui.table.th></x-ui.table.th>
        </x-slot:head>

        @forelse ($categories as $category)
            <x-ui.table.row wire:key="category-{{ $category->id }}">
                <x-ui.table.td class="font-medium break-words">
                    <x-ui.link href="{{ route('panel.settings.categories.edit', ['category' => $category->id]) }}">{{ $category->name }}</x-ui.link>
                    @unless ($category->is_active)
                        <x-ui.badge>{{ __('Switched off') }}</x-ui.badge>
                    @endunless
                </x-ui.table.td>
                <x-ui.table.td>{{ $category->kind?->label() ?? '—' }}</x-ui.table.td>
                <x-ui.table.td class="max-w-xl break-words text-muted">{{ \Illuminate\Support\Str::limit((string) $category->clarify, 160) ?: '—' }}</x-ui.table.td>
                <x-ui.table.td numeric>{{ $category->tickets_count }}</x-ui.table.td>
                <x-ui.table.td actions>
                    <x-ui.button size="sm" :href="route('panel.settings.categories.edit', ['category' => $category->id])">{{ __('Edit') }}</x-ui.button>
                    <x-ui.button size="sm" wire:click="toggle({{ $category->id }})">{{ $category->is_active ? __('Switch off') : __('Switch on') }}</x-ui.button>
                </x-ui.table.td>
            </x-ui.table.row>
        @empty
            <x-ui.table.empty colspan="5">{{ __('No categories yet.') }}</x-ui.table.empty>
        @endforelse
    </x-ui.table>
</div>
