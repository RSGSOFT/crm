<div class="space-y-4">
    @if (session('notice'))
        <x-ui.notice>{{ session('notice') }}</x-ui.notice>
    @endif

    <x-ui.toolbar>
        <x-ui.input type="search" :block="false" class="w-full sm:w-64" wire:model.live.debounce.400ms="search"
                    placeholder="{{ __('Search by name') }}" aria-label="{{ __('Search by name') }}" />

        <x-ui.select :block="false" wire:model.live="type" aria-label="{{ __('Type') }}">
            <option value="">{{ __('Any type') }}</option>
            @foreach ($types as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
        </x-ui.select>

        @if ($canCreate)
            <x-slot:actions>
                <x-ui.button variant="primary" :href="route('panel.clients.create')">
                    <x-heroicon-m-plus class="size-4" aria-hidden="true" />
                    {{ __('Add a client') }}
                </x-ui.button>
            </x-slot:actions>
        @endif
    </x-ui.toolbar>

    <x-ui.table :label="__('Clients')">
        <x-slot:head>
            <x-ui.table.th>{{ __('Name') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Type') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Phone') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Locations') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Chats') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Open tickets') }}</x-ui.table.th>
            <x-ui.table.th></x-ui.table.th>
        </x-slot:head>

        @forelse ($clients as $client)
            @php($canChange = \App\Panel\WorkspaceScope::canManageService($client->workspace_id))
            <x-ui.table.row hover wire:key="client-{{ $client->id }}">
                <x-ui.table.td class="font-medium">
                    @if ($canChange)
                        <x-ui.link href="{{ route('panel.clients.edit', ['company' => $client->uuid]) }}">{{ $client->name }}</x-ui.link>
                    @else
                        {{ $client->name }}
                    @endif
                    @if ($client->auto_created && blank($client->inn) && blank($client->legal_name))
                        <div class="mt-1"><x-ui.badge color="warning">{{ __('From a group name: fill in') }}</x-ui.badge></div>
                    @elseif ($client->inn)
                        <div class="font-mono text-xs font-normal text-muted">{{ __('INN') }} {{ $client->inn }}</div>
                    @endif
                </x-ui.table.td>
                <x-ui.table.td>
                    <x-ui.badge :color="$client->type === \App\Enums\CompanyType::Client ? 'neutral' : 'accent'">{{ $client->type->label() }}</x-ui.badge>
                </x-ui.table.td>
                <x-ui.table.td>{{ $client->phone ?? '—' }}</x-ui.table.td>
                <x-ui.table.td numeric>{{ $client->locations_count }}</x-ui.table.td>
                <x-ui.table.td numeric>{{ $client->conversations_count }}</x-ui.table.td>
                <x-ui.table.td numeric>
                    @if ($client->open_tickets_count > 0)
                        <x-ui.link href="{{ route('panel.tickets.index', ['status' => 'open', 'company' => $client->id]) }}">{{ $client->open_tickets_count }}</x-ui.link>
                    @else
                        <span class="text-muted">0</span>
                    @endif
                </x-ui.table.td>
                <x-ui.table.td actions>
                    @if ($canChange)
                        <x-ui.button size="sm" :href="route('panel.clients.edit', ['company' => $client->uuid])">{{ __('Edit') }}</x-ui.button>
                    @endif
                </x-ui.table.td>
            </x-ui.table.row>
        @empty
            <x-ui.table.empty colspan="7">{{ trim($search) === '' ? __('No clients yet.') : __('No clients match.') }}</x-ui.table.empty>
        @endforelse
    </x-ui.table>

    <x-ui.pagination :paginator="$clients" />
</div>
