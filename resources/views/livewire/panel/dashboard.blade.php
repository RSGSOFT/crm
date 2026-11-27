<div class="space-y-6">
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        @foreach ($stats as $stat)
            <div class="rounded-xl border border-line bg-white p-5">
                <div class="text-sm text-muted">{{ $stat['label'] }}</div>
                <div class="mt-2 text-3xl font-semibold tabular-nums">{{ $stat['value'] }}</div>
            </div>
        @endforeach
    </div>

    <section class="rounded-xl border border-line bg-white">
        <header class="flex items-center justify-between border-b border-line px-5 py-4">
            <h2 class="font-semibold">{{ __('Open tickets') }}</h2>
            <a href="{{ route('panel.tickets.index') }}" class="text-sm font-medium text-accent hover:underline">{{ __('All tickets') }}</a>
        </header>

        @forelse ($tickets as $ticket)
            <a href="{{ route('panel.tickets.show', ['ticket' => $ticket->uuid]) }}" class="flex items-center gap-4 border-b border-line px-5 py-3 text-sm last:border-b-0 hover:bg-ground">
                <span class="w-12 shrink-0 tabular-nums text-muted">#{{ $ticket->id }}</span>
                <span class="min-w-0 flex-1 truncate">{{ $ticket->topic ?? '—' }}</span>
                <span class="hidden w-48 shrink-0 truncate text-muted md:block">{{ $ticket->company?->name ?? __('not linked') }}</span>
                @if ($ticket->first_reply_at === null)
                    <span class="shrink-0 rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-800">{{ __('no answer yet') }}</span>
                @endif
                <span class="w-28 shrink-0 text-right text-muted">{{ $ticket->started_at?->diffForHumans() }}</span>
            </a>
        @empty
            <p class="px-5 py-8 text-center text-sm text-muted">{{ __('No open tickets.') }}</p>
        @endforelse
    </section>
</div>
