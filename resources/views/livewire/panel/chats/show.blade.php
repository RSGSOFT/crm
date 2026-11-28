<div class="space-y-6">
    <x-ui.page-header :title="\App\Crm\TicketPresenter::chatName($chat)" :back="route('panel.chats.index')" :back-label="__('All conversations')" />

    <x-ui.card>
        <x-ui.details>
            <x-ui.details.item :label="__('Chat')">
                {{ $chat->isGroup() ? __('Group') : __('Private') }}
                <div class="font-mono text-xs font-normal text-muted">chat_id {{ $chat->external_chat_id }}</div>
            </x-ui.details.item>
            <x-ui.details.item :label="__('Purpose')">{{ $chat->purpose->label() }}</x-ui.details.item>
            <x-ui.details.item :label="__('Client')">
                {{ $chat->company?->name ?? __('not linked') }}{{ $chat->location ? ' · '.$chat->location->name : '' }}
            </x-ui.details.item>
            <x-ui.details.item :label="__('Tags')">
                @forelse ($chat->tags as $item)
                    <x-ui.badge color="accent">{{ $item->name }}</x-ui.badge>
                @empty
                    —
                @endforelse
            </x-ui.details.item>
            <x-ui.details.item :label="__('Messages')">{{ $total }}</x-ui.details.item>
            <x-ui.details.item :label="__('Last message')">{{ $chat->last_message_at?->diffForHumans() ?? '—' }}</x-ui.details.item>
        </x-ui.details>
    </x-ui.card>

    <div class="sticky top-2 z-10 space-y-3">
        @if ($notice)
            <x-ui.notice :kind="$notice['kind']">{{ $notice['text'] }}</x-ui.notice>
        @endif

        @if ($ticketForm)
            <x-ui.card :title="__('New ticket')"
                       :description="__('Tick the messages that belong to this ticket in the conversation below. Our own messages can be added as answers, but a ticket always starts from a message of the client.')">
                <div class="space-y-4">
                    <x-ui.field :label="__('Short title')" for="ticket-title" error="ticketTitle" required>
                        <x-ui.input id="ticket-title" wire:model="ticketTitle" error="ticketTitle" maxlength="255" />
                    </x-ui.field>

                    <x-ui.field :label="__('Problem description')" for="ticket-description" error="ticketDescription">
                        <x-ui.textarea id="ticket-description" wire:model="ticketDescription" error="ticketDescription" rows="4" />
                    </x-ui.field>

                    <div class="flex flex-wrap items-center gap-3">
                        <x-ui.button variant="primary" wire:click="saveTicket" wire:loading.attr="disabled">{{ __('Create ticket') }}</x-ui.button>
                        <x-ui.button wire:click="fillWithClaude" wire:loading.attr="disabled">{{ __('Fill with Claude') }}</x-ui.button>
                        <x-ui.button variant="ghost" wire:click="cancelTicket">{{ __('Cancel') }}</x-ui.button>
                        <span class="text-sm text-muted">{{ __('Messages ticked: :count', ['count' => count($picked)]) }}</span>
                        <x-ui.loading wire:loading.inline-flex wire:target="fillWithClaude, startTicket">{{ __('Claude is reading the messages…') }}</x-ui.loading>
                    </div>
                </div>
            </x-ui.card>
        @endif
    </div>

    @if ($proposals !== [])
        <x-ui.modal :title="__('Tickets proposed by Claude')" close="cancelProposals"
                    :description="__('Tick one proposal and accept it as a ticket. Tick several to merge them into one ticket: it takes the title of the first ticked one. Go on until the list is empty.')">
            @if ($notice)
                <x-ui.notice :kind="$notice['kind']" class="mb-4">{{ $notice['text'] }}</x-ui.notice>
            @endif

            <div class="divide-y divide-line">
                @foreach ($proposals as $position => $proposal)
                    <div wire:key="proposal-{{ $proposal['messages'][0] ?? $position }}" class="flex gap-3 py-4 first:pt-0 last:pb-0">
                        <x-ui.checkbox wire:model.live="checked" value="{{ $position }}" :label="(string) ($position + 1)" />
                        <div class="min-w-0 flex-1 space-y-2">
                            <x-ui.input wire:model="proposals.{{ $position }}.title" maxlength="255" aria-label="{{ __('Short title') }}" />
                            <x-ui.textarea wire:model="proposals.{{ $position }}.description" rows="3" aria-label="{{ __('Problem description') }}" />
                            <ul class="space-y-1 text-xs text-muted">
                                @foreach ($proposal['messages'] as $id)
                                    @if ($quoted = $messages->firstWhere('id', $id))
                                        <li>{{ $quoted->role === \App\Enums\MessageRole::Assistant ? __('Bot') : ($quoted->contact?->displayName() ?? '—') }}: {{ \Illuminate\Support\Str::limit($quoted->displayText(), 100) }}</li>
                                    @endif
                                @endforeach
                            </ul>
                        </div>
                    </div>
                @endforeach
            </div>

            <x-slot:footer>
                <x-ui.button variant="primary" wire:click="acceptProposals">{{ count($checked) > 1 ? __('Merge into one ticket') : __('Accept as a ticket') }}</x-ui.button>
                <x-ui.button wire:click="dismissProposals">{{ __('Not a ticket') }}</x-ui.button>
                <x-ui.button variant="ghost" wire:click="cancelProposals">{{ __('Close') }}</x-ui.button>
                <span class="text-sm text-muted">{{ __('Left to decide: :count', ['count' => count($proposals)]) }}</span>
            </x-slot:footer>
        </x-ui.modal>
    @endif

    <x-ui.card :title="__('Conversation')" :padded="false">
        @if ($canTicket && ! $ticketForm)
            <x-slot:actions>
                <x-ui.loading wire:loading.inline-flex wire:target="startTicket">{{ __('Claude is reading the messages…') }}</x-ui.loading>
                <x-ui.button size="sm" wire:click="createTicket">{{ __('Create ticket') }}</x-ui.button>
            </x-slot:actions>
        @endif

        @if ($hasOlder)
            <div class="border-b border-line px-5 py-3 text-center">
                <x-ui.button variant="secondary" size="sm" wire:click="older">{{ __('Show older messages') }}</x-ui.button>
            </div>
        @endif

        <x-ui.chat>
            @forelse ($messages as $message)
                @php
                    $isBot = $message->role === \App\Enums\MessageRole::Assistant;
                    $isStaff = ! $isBot && $message->contact?->isStaff();
                    $inClosedTicket = $message->case !== null && ! $message->case->isOpen();
                @endphp
                <x-ui.chat.message wire:key="message-{{ $message->id }}"
                                   :who="$isBot ? 'bot' : ($isStaff ? 'staff' : 'customer')"
                                   :name="$isBot ? __('Bot') : ($message->contact?->displayName() ?? '—')"
                                   :from-id="$isBot ? null : ($message->contact?->external_id ?? '—')"
                                   :time="$message->created_at?->timezone($timezone)->format('Y-m-d H:i')"
                                   :dimmed="$ticketForm && in_array((string) $message->id, $picked, true)">
                    <x-slot:meta>
                        @if ($message->case)
                            <x-ui.link href="{{ route('panel.tickets.show', ['ticket' => $message->case->uuid]) }}">{{ __('Ticket #:id', ['id' => $message->case->id]) }}</x-ui.link>
                        @endif

                        @if ($canTicket && ! $inClosedTicket)
                            @if ($ticketForm)
                                <x-ui.checkbox wire:model.live="picked" value="{{ $message->id }}" :label="__('In the new ticket')" />
                            @elseif (! $isBot && ! $isStaff)
                                <x-ui.button variant="ghost" size="sm" wire:click="startTicket({{ $message->id }})" :disabled="$message->id < $sortedFrom"
                                             :title="$message->id < $sortedFrom ? __('Already sorted: a ticket was started from a later message.') : null">{{ __('Start ticket') }}</x-ui.button>
                            @endif
                        @endif
                    </x-slot:meta>
                    {{ $message->displayText() }}
                </x-ui.chat.message>
            @empty
                <x-ui.empty>{{ __('No messages.') }}</x-ui.empty>
            @endforelse
        </x-ui.chat>
    </x-ui.card>
</div>
