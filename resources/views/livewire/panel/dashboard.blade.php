<div class="space-y-6">
    <x-ui.stats>
        @foreach ($stats as $stat)
            <x-ui.stat :label="$stat['label']" :value="$stat['value']" />
        @endforeach
    </x-ui.stats>

    <x-ui.card :title="__('Open tickets')" :padded="false">
        <x-slot:actions>
            <x-ui.link href="{{ route('panel.tickets.index') }}" class="text-sm">{{ __('All tickets') }}</x-ui.link>
        </x-slot:actions>

        @forelse ($tickets as $ticket)
            <a href="{{ route('panel.tickets.show', ['ticket' => $ticket->uuid]) }}" class="flex items-center gap-4 border-b border-line px-5 py-3 text-sm last:rounded-b-card last:border-b-0 hover:bg-ground">
                <span class="w-12 shrink-0 text-muted tabular-nums">#{{ $ticket->id }}</span>
                <span class="min-w-0 flex-1 truncate">{{ $ticket->topic ?? '—' }}</span>
                <span class="hidden w-48 shrink-0 truncate text-muted md:block">{{ $ticket->company?->name ?? __('not linked') }}</span>
                @if ($ticket->first_reply_at === null)
                    <x-ui.badge color="warning" class="shrink-0">{{ __('no answer yet') }}</x-ui.badge>
                @endif
                <span class="hidden w-28 shrink-0 text-right text-muted sm:block">{{ $ticket->started_at?->diffForHumans() }}</span>
            </a>
        @empty
            <x-ui.empty>{{ __('No open tickets.') }}</x-ui.empty>
        @endforelse
    </x-ui.card>
</div>
