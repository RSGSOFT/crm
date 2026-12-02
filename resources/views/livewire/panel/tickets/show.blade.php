<div class="space-y-6">
    <x-ui.back-link :href="route('panel.tickets.index')">{{ __('All tickets') }}</x-ui.back-link>

    @if ($notice)
        <x-ui.notice>{{ $notice }}</x-ui.notice>
    @endif

    <x-ui.card :title="$ticket->topic ?? '—'">
        <x-slot:actions>
            @if ($ticket->kind)
                <x-ui.badge color="accent">{{ $ticket->kind->label() }}</x-ui.badge>
            @endif
            @if ($ticket->category)
                <x-ui.badge color="info">{{ $ticket->category->name }}</x-ui.badge>
            @endif
            <x-ui.badge :color="\App\Crm\TicketPresenter::statusColor($ticket->status)">{{ $ticket->status->label() }}</x-ui.badge>
        </x-slot:actions>

        @if (filled($ticket->summary))
            <x-ui.field :label="__('Problem description')" class="mb-4">
                <p class="whitespace-pre-wrap">{{ $ticket->summary }}</p>
            </x-ui.field>
        @endif

        <x-ui.details>
            <x-ui.details.item :label="__('Client')">
                {{ $ticket->company?->name ?? __('not linked') }}{{ $ticket->location ? ' · '.$ticket->location->name : '' }}
            </x-ui.details.item>

            <x-ui.details.item :label="__('Chat')">
                {{ \App\Crm\TicketPresenter::chatName($ticket->conversation) }}
                <div class="font-mono text-xs font-normal text-muted">chat_id {{ $ticket->conversation?->external_chat_id ?? '—' }}</div>
                @if ($ticket->conversation?->tags->isNotEmpty())
                    <div class="mt-1 flex flex-wrap gap-1">
                        @foreach ($ticket->conversation->tags as $item)
                            <x-ui.badge color="accent">{{ $item->name }}</x-ui.badge>
                        @endforeach
                    </div>
                @endif
            </x-ui.details.item>

            <x-ui.details.item :label="__('Opened by')">
                {{ $ticket->openedBy?->displayName() ?? '—' }}
                <div class="font-mono text-xs font-normal text-muted">from_id {{ $ticket->openedBy?->external_id ?? '—' }}{{ $ticket->openedBy?->username ? ' · @'.$ticket->openedBy->username : '' }}</div>
            </x-ui.details.item>

            <x-ui.details.item :label="__('Opened')">
                {{ $ticket->started_at?->timezone($timezone)->format('Y-m-d H:i') }}
            </x-ui.details.item>

            @if ($ticket->startedOutsideWorkingHours())
                <x-ui.details.item :label="__('Counted from')">
                    {{ $ticket->work_started_at->timezone($timezone)->format('Y-m-d H:i') }}
                    <div class="text-xs font-normal text-muted">{{ __('It came outside working hours, so it waits for the next working hour.') }}</div>
                </x-ui.details.item>
            @endif

            <x-ui.details.item :label="__('First answer after (working time)')">
                {{ \App\Crm\TicketPresenter::workSpan($ticket->started_at, $ticket->first_reply_at) ?? __('no answer yet') }}
            </x-ui.details.item>

            <x-ui.details.item :label="__('First answer by an employee after (working time)')">
                {{ \App\Crm\TicketPresenter::workSpan($ticket->started_at, $ticket->first_staff_reply_at) ?? __('no answer yet') }}
            </x-ui.details.item>

            <x-ui.details.item :label="__('Client\'s verdict')">
                {{ \App\Crm\TicketPresenter::verdict($ticket) }}
            </x-ui.details.item>

            @unless ($ticket->isOpen())
                <x-ui.details.item :label="__('Closed')">
                    {{ $ticket->ended_at?->timezone($timezone)->format('Y-m-d H:i') }}
                </x-ui.details.item>

                <x-ui.details.item :label="__('How it was closed')">
                    {{ \App\Crm\TicketPresenter::closedHow($ticket) }}
                </x-ui.details.item>
            @endunless

            <x-ui.details.item :label="__('Employee')">
                @if ($canWork && $ticket->isOpen())
                    <div class="mt-1 flex flex-wrap items-center gap-2 font-normal">
                        <x-ui.select :block="false" size="sm" wire:model="assignee" aria-label="{{ __('Employee') }}">
                            <option value="">{{ __('nobody yet') }}</option>
                            @foreach ($employees as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </x-ui.select>
                        <x-ui.button size="sm" wire:click="assign">{{ __('Assign') }}</x-ui.button>
                    </div>
                @else
                    {{ $ticket->assignee?->displayName() ?? __('nobody yet') }}
                @endif
            </x-ui.details.item>
        </x-ui.details>

        @if ($canWork && $ticket->isOpen())
            <x-slot:footer>
                <x-ui.button variant="primary" wire:click="close"
                             :confirm="__('The ticket is marked as solved. If the client writes again, a new ticket opens.')">
                    {{ __('Close the ticket') }}
                </x-ui.button>

                @if ($mergeable !== [])
                    <x-ui.select :block="false" wire:model="mergeWith" aria-label="{{ __('Join another ticket into this one') }}">
                        <option value="">{{ __('Join another ticket into this one') }}</option>
                        @foreach ($mergeable as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </x-ui.select>
                    <x-ui.button wire:click="merge"
                                 :confirm="__('The messages of the chosen ticket move here and that ticket disappears. This cannot be undone.')">
                        {{ __('Join') }}
                    </x-ui.button>
                @endif
            </x-slot:footer>
        @endif
    </x-ui.card>

    @if ($seesReport)
        <x-ui.card :title="__('AI solution and report')">
            <x-slot:actions>
                @if ($report?->report_at)
                    <x-ui.badge :color="\App\Models\TicketReport::verdictColor($report->verdict)">{{ \App\Models\TicketReport::verdictLabel($report->verdict) }}</x-ui.badge>
                @endif
            </x-slot:actions>

            @if ($report?->solution_at === null)
                <x-ui.empty>{{ $report?->error ? __('The AI could not write its solution yet: :error', ['error' => $report->error]) : __('The AI writes its solution within a few minutes after the ticket opens.') }}</x-ui.empty>
            @else
                <x-ui.details>
                    <x-ui.details.item :label="__('What the AI proposed when the ticket opened')">
                        <p class="whitespace-pre-wrap font-normal">{{ $report->solution }}</p>
                        <div class="mt-1 text-xs font-normal text-muted">
                            {{ $report->used_knowledge ? __('From the knowledge base') : __('The knowledge base had nothing on this') }} · {{ \App\Models\TicketReport::confidenceLabel($report->confidence) }}
                        </div>
                    </x-ui.details.item>

                    @if ($report->report_at)
                        <x-ui.details.item :label="__('How it was actually solved')">
                            <p class="whitespace-pre-wrap font-normal">{{ $report->how_solved ?? '—' }}</p>
                        </x-ui.details.item>

                        @if ($report->staff_status)
                            <x-ui.details.item :label="__('Employee\'s report')">
                                <div class="font-normal">
                                    {{ \App\Models\TicketReport::staffLabel($report->staff_status) }}@if ($report->staffContact) · {{ $report->staffContact->displayName() }}@endif
                                </div>
                                @if (filled($report->staff_answer))
                                    <p class="mt-1 whitespace-pre-wrap font-normal text-muted">{{ $report->staff_answer }}</p>
                                @endif
                            </x-ui.details.item>
                        @endif

                        @if (filled($report->missing_knowledge))
                            <x-ui.details.item :label="__('Missing knowledge')">
                                <p class="whitespace-pre-wrap font-normal">{{ $report->missing_knowledge }}</p>
                            </x-ui.details.item>
                        @endif

                        @if (filled($report->knowledge_draft))
                            <x-ui.details.item :label="__('Draft for the knowledge base')">
                                <p class="whitespace-pre-wrap font-normal">{{ $report->knowledge_draft }}</p>
                                <div class="mt-2 font-normal">
                                    @if ($report->knowledge_document_id)
                                        <x-ui.link href="{{ route('panel.knowledge.edit', ['document' => $report->knowledge_document_id]) }}">{{ __('Added to knowledge as a draft') }}</x-ui.link>
                                    @elseif ($canTeach)
                                        <x-ui.button size="sm" wire:click="addToKnowledge">{{ __('Add to knowledge as a draft') }}</x-ui.button>
                                    @endif
                                </div>
                            </x-ui.details.item>
                        @endif
                    @elseif ($ticket->isOpen())
                        <x-ui.details.item :label="__('Report')">
                            <span class="font-normal text-muted">{{ __('The report is written after the ticket is closed.') }}</span>
                        </x-ui.details.item>
                    @endif
                </x-ui.details>
            @endif
        </x-ui.card>
    @endif

    <x-ui.card :title="$wholeChat ? __('Whole chat') : __('Messages of this ticket')" :padded="false">
        <x-slot:actions>
            <x-ui.button size="sm" wire:click="$toggle('wholeChat')">
                {{ $wholeChat ? __('Show only this ticket') : __('Show the whole chat') }}
            </x-ui.button>
        </x-slot:actions>

        <x-ui.chat>
            @forelse ($messages as $message)
                @php
                    $isBot = $message->role === \App\Enums\MessageRole::Assistant;
                    $isStaff = ! $isBot && $message->contact?->isStaff();
                    $outside = $wholeChat && $message->case_id !== $ticket->id;
                @endphp
                <x-ui.chat.message wire:key="message-{{ $message->id }}"
                                   :who="$isBot ? 'bot' : ($isStaff ? 'staff' : 'customer')"
                                   :name="$isBot ? __('Bot') : ($message->contact?->displayName() ?? '—')"
                                   :from-id="$isBot ? null : ($message->contact?->external_id ?? '—')"
                                   :time="$message->created_at?->timezone($timezone)->format('Y-m-d H:i')"
                                   :ticket="$outside ? ($message->case_id ? __('Ticket #:id', ['id' => $message->case_id]) : __('outside tickets')) : null"
                                   :dimmed="$outside">{{ $message->displayText() }}</x-ui.chat.message>
            @empty
                <x-ui.empty>{{ __('No messages.') }}</x-ui.empty>
            @endforelse
        </x-ui.chat>
    </x-ui.card>
</div>
