<div class="space-y-4">
    @if (session('notice'))
        <x-ui.notice>{{ session('notice') }}</x-ui.notice>
    @endif

    <x-ui.notice kind="info">{{ __('A role says what a person does in our company and what they may open in the CRM. You keep the list yourself; the AI reads the description when it works with employees, tickets and tasks.') }}</x-ui.notice>

    @if ($canManage)
        <x-ui.toolbar>
            <x-ui.button variant="primary" :href="route('panel.positions.create')">{{ __('Add a role') }}</x-ui.button>
        </x-ui.toolbar>
    @endif

    <x-ui.table :label="__('Roles')">
        <x-slot:head>
            <x-ui.table.th>{{ __('Role') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Description for the AI') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Access to the CRM') }}</x-ui.table.th>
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
                    @if ($position->access)
                        <x-ui.badge color="accent">{{ $position->access->accessLabel() }}</x-ui.badge>
                    @else
                        <span class="text-muted">{{ __('no access') }}</span>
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
            <x-ui.table.empty colspan="6">{{ __('No roles yet.') }}</x-ui.table.empty>
        @endforelse
    </x-ui.table>
</div>
