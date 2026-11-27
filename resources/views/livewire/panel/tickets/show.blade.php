<div class="space-y-6">
    <a href="{{ route('panel.tickets.index') }}" class="text-sm font-medium text-accent hover:underline">← {{ __('All tickets') }}</a>

    @if ($notice)
        <div class="rounded-lg bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-800">{{ $notice }}</div>
    @endif

    <section class="rounded-xl border border-line bg-white">
        <header class="flex flex-wrap items-center gap-3 border-b border-line px-5 py-4">
            <h2 class="min-w-0 flex-1 truncate font-semibold">{{ $ticket->topic ?? '—' }}</h2>
            <span @class(['rounded-full px-2.5 py-0.5 text-xs font-semibold',
                'bg-amber-100 text-amber-800' => $ticket->status === \App\Enums\CaseStatus::Open,
                'bg-emerald-100 text-emerald-800' => $ticket->status === \App\Enums\CaseStatus::Resolved,
                'bg-red-100 text-red-800' => $ticket->status === \App\Enums\CaseStatus::Abandoned])>{{ $ticket->status->label() }}</span>
        </header>

        <dl class="grid grid-cols-1 gap-x-8 gap-y-4 px-5 py-5 text-sm sm:grid-cols-2 xl:grid-cols-3">
            <div>
                <dt class="text-muted">{{ __('Client') }}</dt>
                <dd class="mt-0.5 font-medium">{{ $ticket->company?->name ?? __('not linked') }}{{ $ticket->location ? ' · '.$ticket->location->name : '' }}</dd>
            </div>
            <div>
                <dt class="text-muted">{{ __('Chat') }}</dt>
                <dd class="mt-0.5 font-medium">{{ \App\Crm\TicketPresenter::chatName($ticket->conversation) }}</dd>
                <dd class="font-mono text-xs text-muted">chat_id {{ $ticket->conversation?->external_chat_id ?? '—' }}</dd>
                @if ($ticket->conversation?->tags->isNotEmpty())
                    <dd class="mt-1 flex flex-wrap gap-1">
                        @foreach ($ticket->conversation->tags as $item)
                            <span class="rounded-full bg-accent/10 px-2 py-0.5 text-xs font-semibold text-accent">{{ $item->name }}</span>
                        @endforeach
                    </dd>
                @endif
            </div>
            <div>
                <dt class="text-muted">{{ __('Opened by') }}</dt>
                <dd class="mt-0.5 font-medium">{{ $ticket->openedBy?->displayName() ?? '—' }}</dd>
                <dd class="font-mono text-xs text-muted">from_id {{ $ticket->openedBy?->external_id ?? '—' }}{{ $ticket->openedBy?->username ? ' · @'.$ticket->openedBy->username : '' }}</dd>
            </div>
            <div>
                <dt class="text-muted">{{ __('Opened') }}</dt>
                <dd class="mt-0.5 font-medium">{{ $ticket->started_at?->timezone($timezone)->format('Y-m-d H:i') }}</dd>
            </div>
            <div>
                <dt class="text-muted">{{ __('First answer after') }}</dt>
                <dd class="mt-0.5 font-medium">{{ \App\Crm\TicketPresenter::span($ticket->started_at, $ticket->first_reply_at) ?? __('no answer yet') }}</dd>
            </div>
            <div>
                <dt class="text-muted">{{ __('First answer by an employee after') }}</dt>
                <dd class="mt-0.5 font-medium">{{ \App\Crm\TicketPresenter::span($ticket->started_at, $ticket->first_staff_reply_at) ?? __('no answer yet') }}</dd>
            </div>
            <div>
                <dt class="text-muted">{{ __('Client\'s verdict') }}</dt>
                <dd class="mt-0.5 font-medium">{{ \App\Crm\TicketPresenter::verdict($ticket) }}</dd>
            </div>
            @unless ($ticket->isOpen())
                <div>
                    <dt class="text-muted">{{ __('Closed') }}</dt>
                    <dd class="mt-0.5 font-medium">{{ $ticket->ended_at?->timezone($timezone)->format('Y-m-d H:i') }}</dd>
                </div>
                <div>
                    <dt class="text-muted">{{ __('How it was closed') }}</dt>
                    <dd class="mt-0.5 font-medium">{{ \App\Crm\TicketPresenter::closedHow($ticket) }}</dd>
                </div>
            @endunless
            <div>
                <dt class="text-muted">{{ __('Employee') }}</dt>
                @if ($canWork && $ticket->isOpen())
                    <dd class="mt-1 flex items-center gap-2">
                        <select wire:model="assignee" aria-label="{{ __('Employee') }}" class="rounded-lg border border-line bg-white px-3 py-1.5 text-sm">
                            <option value="">{{ __('nobody yet') }}</option>
                            @foreach ($employees as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        <button type="button" wire:click="assign" class="rounded-lg border border-line bg-white px-3 py-1.5 text-sm font-semibold hover:bg-ground">{{ __('Assign') }}</button>
                    </dd>
                @else
                    <dd class="mt-0.5 font-medium">{{ $ticket->assignee?->displayName() ?? __('nobody yet') }}</dd>
                @endif
            </div>
        </dl>

        @if ($canWork && $ticket->isOpen())
            <footer class="border-t border-line px-5 py-4">
                <button type="button" wire:click="close"
                        wire:confirm="{{ __('The ticket is marked as solved. If the client writes again, a new ticket opens.') }}"
                        class="rounded-lg bg-emerald-600 px-4 py-2 text-sm font-semibold text-white hover:bg-emerald-700">
                    {{ __('Close the ticket') }}
                </button>
            </footer>
        @endif
    </section>

    <section class="rounded-xl border border-line bg-white">
        <header class="flex flex-wrap items-center justify-between gap-3 border-b border-line px-5 py-4">
            <h2 class="font-semibold">{{ $wholeChat ? __('Whole chat') : __('Messages of this ticket') }}</h2>
            <button type="button" wire:click="$toggle('wholeChat')" class="rounded-lg border border-line bg-white px-3 py-1.5 text-sm font-semibold hover:bg-ground">
                {{ $wholeChat ? __('Show only this ticket') : __('Show the whole chat') }}
            </button>
        </header>

        <div class="divide-y divide-line">
            @forelse ($messages as $message)
                @php
                    $isBot = $message->role === \App\Enums\MessageRole::Assistant;
                    $isStaff = ! $isBot && $message->contact?->isStaff();
                    $outside = $wholeChat && $message->case_id !== $ticket->id;
                @endphp
                <div wire:key="message-{{ $message->id }}" @class(['px-5 py-3', 'bg-ground/60' => $outside])>
                    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs">
                        <span class="font-semibold text-ink">{{ $isBot ? __('Bot') : ($message->contact?->displayName() ?? '—') }}</span>
                        @if ($isBot)
                            <span class="rounded-full bg-sky-100 px-2 py-0.5 font-semibold text-sky-800">{{ __('Bot') }}</span>
                        @elseif ($isStaff)
                            <span class="rounded-full bg-emerald-100 px-2 py-0.5 font-semibold text-emerald-800">{{ __('Our employee') }}</span>
                        @endif
                        @unless ($isBot)
                            <span class="font-mono text-muted">from_id {{ $message->contact?->external_id ?? '—' }}</span>
                        @endunless
                        <span class="text-muted">{{ $message->created_at?->timezone($timezone)->format('Y-m-d H:i') }}</span>
                        @if ($outside)
                            <span class="text-muted">{{ $message->case_id ? __('Ticket #:id', ['id' => $message->case_id]) : __('outside tickets') }}</span>
                        @endif
                    </div>
                    <div class="mt-1 whitespace-pre-wrap break-words text-sm">{{ $message->displayText() }}</div>
                </div>
            @empty
                <p class="px-5 py-8 text-center text-sm text-muted">{{ __('No messages.') }}</p>
            @endforelse
        </div>
    </section>
</div>
