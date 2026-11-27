<div class="space-y-4">
    <div class="flex flex-wrap items-center gap-3">
        <input type="search" wire:model.live.debounce.400ms="search" placeholder="{{ __('Search by topic') }}"
               class="w-64 rounded-lg border border-line bg-white px-3 py-2 text-sm focus:border-accent focus:outline-none focus:ring-2 focus:ring-accent/30">

        <select wire:model.live="status" aria-label="{{ __('Status') }}" class="rounded-lg border border-line bg-white px-3 py-2 text-sm">
            <option value="">{{ __('Any status') }}</option>
            @foreach ($statuses as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
        </select>

        <select wire:model.live="company" aria-label="{{ __('Client') }}" class="rounded-lg border border-line bg-white px-3 py-2 text-sm">
            <option value="">{{ __('Any client') }}</option>
            @foreach ($companies as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
        </select>

        <select wire:model.live="employee" aria-label="{{ __('Employee') }}" class="rounded-lg border border-line bg-white px-3 py-2 text-sm">
            <option value="">{{ __('Any employee') }}</option>
            @foreach ($employees as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
        </select>

        <select wire:model.live="tag" aria-label="{{ __('Tags') }}" class="rounded-lg border border-line bg-white px-3 py-2 text-sm">
            <option value="">{{ __('Any tag') }}</option>
            @foreach ($tags as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
        </select>
    </div>

    <div class="overflow-x-auto rounded-xl border border-line bg-white">
        <table class="w-full text-left text-sm">
            <thead class="border-b border-line bg-ground text-xs uppercase tracking-wide text-muted">
                <tr>
                    <th class="px-4 py-3 font-semibold">{{ __('Ticket') }}</th>
                    <th class="px-4 py-3 font-semibold">{{ __('Topic') }}</th>
                    <th class="px-4 py-3 font-semibold">{{ __('Client') }}</th>
                    <th class="px-4 py-3 font-semibold">{{ __('Status') }}</th>
                    <th class="px-4 py-3 font-semibold">{{ __('Employee') }}</th>
                    <th class="px-4 py-3 font-semibold">{{ __('First answer after') }}</th>
                    <th class="px-4 py-3 font-semibold">{{ __('Opened') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-line">
                @forelse ($tickets as $ticket)
                    <tr wire:key="ticket-{{ $ticket->id }}" class="hover:bg-ground">
                        <td class="px-4 py-3 tabular-nums">
                            <a href="{{ route('panel.tickets.show', ['ticket' => $ticket->uuid]) }}" class="font-semibold text-accent hover:underline">#{{ $ticket->id }}</a>
                        </td>
                        <td class="max-w-md px-4 py-3">
                            <a href="{{ route('panel.tickets.show', ['ticket' => $ticket->uuid]) }}" class="block">
                                <span class="block truncate">{{ $ticket->topic ?? '—' }}</span>
                                <span class="block truncate text-xs text-muted">{{ \App\Crm\TicketPresenter::chatName($ticket->conversation) }}</span>
                                @if ($ticket->conversation?->tags->isNotEmpty())
                                    <span class="mt-1 flex flex-wrap gap-1">
                                        @foreach ($ticket->conversation->tags as $item)
                                            <span class="rounded-full bg-accent/10 px-2 py-0.5 text-xs font-semibold text-accent">{{ $item->name }}</span>
                                        @endforeach
                                    </span>
                                @endif
                            </a>
                        </td>
                        <td class="px-4 py-3">{{ $ticket->company?->name ?? __('not linked') }}</td>
                        <td class="px-4 py-3">
                            <span @class(['rounded-full px-2.5 py-0.5 text-xs font-semibold',
                                'bg-amber-100 text-amber-800' => $ticket->status === \App\Enums\CaseStatus::Open,
                                'bg-emerald-100 text-emerald-800' => $ticket->status === \App\Enums\CaseStatus::Resolved,
                                'bg-red-100 text-red-800' => $ticket->status === \App\Enums\CaseStatus::Abandoned])>{{ $ticket->status->label() }}</span>
                        </td>
                        <td class="px-4 py-3">{{ $ticket->assignee?->displayName() ?? __('nobody yet') }}</td>
                        <td class="px-4 py-3">{{ \App\Crm\TicketPresenter::span($ticket->started_at, $ticket->first_reply_at) ?? __('no answer yet') }}</td>
                        <td class="px-4 py-3 text-muted">{{ $ticket->started_at?->diffForHumans() }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="7" class="px-4 py-10 text-center text-muted">{{ __('No tickets match.') }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div>{{ $tickets->links() }}</div>
</div>
