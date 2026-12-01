<div class="space-y-4">
    <x-ui.toolbar>
        <x-ui.input type="search" :block="false" class="w-full sm:w-64" wire:model.live.debounce.400ms="search"
                    placeholder="{{ __('Search by topic') }}" aria-label="{{ __('Search by topic') }}" />

        <x-ui.select :block="false" wire:model.live="status" aria-label="{{ __('Status') }}">
            <option value="">{{ __('Any status') }}</option>
            @foreach ($statuses as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
        </x-ui.select>

        <x-ui.select :block="false" wire:model.live="company" aria-label="{{ __('Client') }}">
            <option value="">{{ __('Any client') }}</option>
            @foreach ($companies as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
        </x-ui.select>

        <x-ui.select :block="false" wire:model.live="employee" aria-label="{{ __('Employee') }}">
            <option value="">{{ __('Any employee') }}</option>
            @foreach ($employees as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
        </x-ui.select>

        <x-ui.select :block="false" wire:model.live="tag" aria-label="{{ __('Tags') }}">
            <option value="">{{ __('Any tag') }}</option>
            @foreach ($tags as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
        </x-ui.select>
    </x-ui.toolbar>

    <x-ui.table :label="__('Tickets')">
        <x-slot:head>
            <x-ui.table.th>{{ __('Ticket') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Topic') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Client') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Status') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Employee') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('First answer after') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Opened') }}</x-ui.table.th>
        </x-slot:head>

        @forelse ($tickets as $ticket)
            <x-ui.table.row hover wire:key="ticket-{{ $ticket->id }}">
                <x-ui.table.td numeric>
                    <x-ui.link href="{{ route('panel.tickets.show', ['ticket' => $ticket->uuid]) }}" class="font-semibold">#{{ $ticket->id }}</x-ui.link>
                </x-ui.table.td>
                <x-ui.table.td class="max-w-md">
                    <a href="{{ route('panel.tickets.show', ['ticket' => $ticket->uuid]) }}" class="block">
                        <span class="block truncate">{{ $ticket->topic ?? '—' }}</span>
                        <span class="block truncate text-xs text-muted">{{ \App\Crm\TicketPresenter::chatName($ticket->conversation) }}</span>
                        @if ($ticket->conversation?->tags->isNotEmpty())
                            <span class="mt-1 flex flex-wrap gap-1">
                                @foreach ($ticket->conversation->tags as $item)
                                    <x-ui.badge color="accent">{{ $item->name }}</x-ui.badge>
                                @endforeach
                            </span>
                        @endif
                    </a>
                </x-ui.table.td>
                <x-ui.table.td>{{ $ticket->company?->name ?? __('not linked') }}</x-ui.table.td>
                <x-ui.table.td>
                    <x-ui.badge :color="\App\Crm\TicketPresenter::statusColor($ticket->status)">{{ $ticket->status->label() }}</x-ui.badge>
                    @if ($ticket->kind || $ticket->category)
                        <div class="mt-1 text-xs text-muted">{{ collect([$ticket->kind?->label(), $ticket->category?->name])->filter()->implode(' · ') }}</div>
                    @endif
                </x-ui.table.td>
                <x-ui.table.td>{{ $ticket->assignee?->displayName() ?? __('nobody yet') }}</x-ui.table.td>
                <x-ui.table.td>{{ \App\Crm\TicketPresenter::workSpan($ticket->started_at, $ticket->first_reply_at) ?? __('no answer yet') }}</x-ui.table.td>
                <x-ui.table.td muted>{{ $ticket->started_at?->diffForHumans() }}</x-ui.table.td>
            </x-ui.table.row>
        @empty
            <x-ui.table.empty colspan="7">{{ __('No tickets match.') }}</x-ui.table.empty>
        @endforelse
    </x-ui.table>

    <x-ui.pagination :paginator="$tickets" />
</div>
