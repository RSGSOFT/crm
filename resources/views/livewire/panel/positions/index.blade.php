<div class="space-y-4">
    @if (session('notice'))
        <x-ui.notice>{{ session('notice') }}</x-ui.notice>
    @endif

    <x-ui.notice kind="info">{{ __('Positions say what each of our people does. You keep the list yourself; the AI reads the description when it works with employees, tickets and tasks. A position opens nothing in the CRM: access is the role on the employee card.') }}</x-ui.notice>

    @if ($canManage)
        <x-ui.toolbar>
            <x-ui.button variant="primary" :href="route('panel.positions.create')">{{ __('Add a position') }}</x-ui.button>
        </x-ui.toolbar>
    @endif

    <x-ui.table :label="__('Positions')">
        <x-slot:head>
            <x-ui.table.th>{{ __('Position') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Description for the AI') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Tickets') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('People') }}</x-ui.table.th>
            <x-ui.table.th></x-ui.table.th>
        </x-slot:head>

        @forelse ($positions as $position)
            <x-ui.table.row wire:key="position-{{ $position->id }}">
                <x-ui.table.td class="font-medium break-words">
                    {{ $position->name }}
                    @unless ($position->is_active)
                        <x-ui.badge>{{ __('Switched off') }}</x-ui.badge>
                    @endunless
                </x-ui.table.td>
                <x-ui.table.td class="max-w-xl break-words">
                    @if (filled($position->description))
                        <span class="text-muted">{{ \Illuminate\Support\Str::limit($position->description, 160) }}</span>
                    @else
                        <x-ui.badge color="warning">{{ __('Not described yet') }}</x-ui.badge>
                    @endif
                </x-ui.table.td>
                <x-ui.table.td>
                    @if ($position->takes_tickets)
                        <x-ui.badge color="success">{{ __('can be assigned') }}</x-ui.badge>
                    @else
                        <span class="text-muted">—</span>
                    @endif
                </x-ui.table.td>
                <x-ui.table.td>{{ $position->contacts_count }}</x-ui.table.td>
                <x-ui.table.td actions>
                    <x-ui.button size="sm" :href="route('panel.positions.edit', ['position' => $position->id])">{{ $canManage ? __('Edit') : __('Open the card') }}</x-ui.button>
                </x-ui.table.td>
            </x-ui.table.row>
        @empty
            <x-ui.table.empty colspan="5">{{ __('No positions yet.') }}</x-ui.table.empty>
        @endforelse
    </x-ui.table>
</div>
