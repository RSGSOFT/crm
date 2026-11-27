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

    <x-ui.card :title="__('Conversation')" :padded="false">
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
                @endphp
                <x-ui.chat.message wire:key="message-{{ $message->id }}"
                                   :who="$isBot ? 'bot' : ($isStaff ? 'staff' : 'customer')"
                                   :name="$isBot ? __('Bot') : ($message->contact?->displayName() ?? '—')"
                                   :from-id="$isBot ? null : ($message->contact?->external_id ?? '—')"
                                   :time="$message->created_at?->timezone($timezone)->format('Y-m-d H:i')">
                    @if ($message->case)
                        <x-slot:meta>
                            <x-ui.link href="{{ route('panel.tickets.show', ['ticket' => $message->case->uuid]) }}">{{ __('Ticket #:id', ['id' => $message->case->id]) }}</x-ui.link>
                        </x-slot:meta>
                    @endif
                    {{ $message->displayText() }}
                </x-ui.chat.message>
            @empty
                <x-ui.empty>{{ __('No messages.') }}</x-ui.empty>
            @endforelse
        </x-ui.chat>
    </x-ui.card>
</div>
