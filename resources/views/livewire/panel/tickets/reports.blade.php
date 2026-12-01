<div class="space-y-4">
    <x-ui.notice kind="info">{{ __('When a ticket opens, the AI writes its own solution from the client\'s words and the knowledge base. When the ticket closes, it compares that with what our people did. Operators do not see this yet, so the numbers show honestly how often the AI would have been right.') }}</x-ui.notice>

    <x-ui.stats>
        <x-ui.stat :label="__('Reports in the last :days days', ['days' => $days])" :value="$all" />
        <x-ui.stat :label="__('AI was right')" :value="$share(\App\Models\TicketReport::MATCHED)">{{ __('partly: :share', ['share' => $share(\App\Models\TicketReport::PARTLY)]) }}</x-ui.stat>
        <x-ui.stat :label="__('No knowledge')" :value="$share(\App\Models\TicketReport::NO_KNOWLEDGE)">{{ __('AI was wrong: :share', ['share' => $share(\App\Models\TicketReport::DIFFERENT)]) }}</x-ui.stat>
        <x-ui.stat :label="__('Not seen in the chat')" :value="$share(\App\Models\TicketReport::NOT_IN_CHAT)">{{ __('solved by phone, AnyDesk or a visit') }}</x-ui.stat>
    </x-ui.stats>

    <x-ui.toolbar>
        <x-ui.select :block="false" wire:model.live="verdict" aria-label="{{ __('Verdict') }}">
            <option value="">{{ __('Any verdict') }}</option>
            @foreach ($verdicts as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
        </x-ui.select>
    </x-ui.toolbar>

    <x-ui.table :label="__('AI ticket reports')">
        <x-slot:head>
            <x-ui.table.th>#</x-ui.table.th>
            <x-ui.table.th>{{ __('Ticket') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Verdict') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Missing knowledge') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Employee') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Closed') }}</x-ui.table.th>
        </x-slot:head>

        @forelse ($reports as $report)
            <x-ui.table.row hover wire:key="report-{{ $report->id }}">
                <x-ui.table.td numeric>
                    @if ($report->ticket)
                        <x-ui.link href="{{ route('panel.tickets.show', ['ticket' => $report->ticket->uuid]) }}" class="font-semibold">#{{ $report->ticket->id }}</x-ui.link>
                    @endif
                </x-ui.table.td>
                <x-ui.table.td class="max-w-md">
                    <span class="block truncate">{{ $report->ticket?->topic ?? '—' }}</span>
                    <span class="block truncate text-xs text-muted">{{ $report->ticket?->company?->name ?? __('not linked') }}</span>
                </x-ui.table.td>
                <x-ui.table.td>
                    <x-ui.badge :color="\App\Models\TicketReport::verdictColor($report->verdict)">{{ \App\Models\TicketReport::verdictLabel($report->verdict) }}</x-ui.badge>
                    @if (filled($report->knowledge_draft) && $report->knowledge_document_id === null)
                        <div class="mt-1 text-xs text-muted">{{ __('has a knowledge draft') }}</div>
                    @endif
                </x-ui.table.td>
                <x-ui.table.td class="max-w-md break-words">{{ \Illuminate\Support\Str::limit((string) $report->missing_knowledge, 160) ?: '—' }}</x-ui.table.td>
                <x-ui.table.td>{{ $report->ticket?->assignee?->displayName() ?? '—' }}</x-ui.table.td>
                <x-ui.table.td muted>{{ $report->ticket?->ended_at?->timezone($timezone)->format('d.m.Y H:i') }}</x-ui.table.td>
            </x-ui.table.row>
        @empty
            <x-ui.table.empty colspan="6">{{ __('No reports yet. A report is written a few minutes after a ticket is closed.') }}</x-ui.table.empty>
        @endforelse
    </x-ui.table>

    <x-ui.pagination :paginator="$reports" />
</div>
