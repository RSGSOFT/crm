<div class="space-y-4">
    <x-ui.toolbar>
        <x-ui.select :block="false" wire:model.live="bot" aria-label="{{ __('Bot') }}">
            <option value="">{{ __('Any bot') }}</option>
            @foreach ($bots as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
        </x-ui.select>
    </x-ui.toolbar>

    <x-ui.table :label="__('Checks')">
        <x-slot:head>
            <x-ui.table.th>{{ __('Check') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Bot') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Status') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Result') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Started') }}</x-ui.table.th>
        </x-slot:head>

        @forelse ($checks as $check)
            <x-ui.table.row hover wire:key="check-{{ $check->id }}">
                <x-ui.table.td numeric>
                    <x-ui.link href="{{ route('panel.checks.show', ['check' => $check->id]) }}" class="font-semibold">#{{ $check->id }}</x-ui.link>
                </x-ui.table.td>
                <x-ui.table.td>{{ $check->bot?->name ?? '—' }}</x-ui.table.td>
                <x-ui.table.td>
                    <x-ui.badge :color="\App\Panel\CheckPresenter::statusColor($check->status)">{{ $check->status->label() }}</x-ui.badge>
                </x-ui.table.td>
                <x-ui.table.td class="max-w-xl break-words">
                    <a href="{{ route('panel.checks.show', ['check' => $check->id]) }}" class="block">{{ \App\Panel\CheckPresenter::headline($check) }}</a>
                </x-ui.table.td>
                <x-ui.table.td muted>{{ $check->created_at?->diffForHumans() ?? '—' }}</x-ui.table.td>
            </x-ui.table.row>
        @empty
            <x-ui.table.empty colspan="5">{{ __('No checks yet. A check is started with "Run the check" on a bot\'s Teach page.') }}</x-ui.table.empty>
        @endforelse
    </x-ui.table>

    <x-ui.pagination :paginator="$checks" />
</div>
