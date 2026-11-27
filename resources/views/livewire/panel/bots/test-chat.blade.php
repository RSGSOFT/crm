<div class="max-w-4xl space-y-6">
    <x-ui.page-header :title="__('Test chat').': '.$bot->name"
                      :subtitle="__('Nothing here reaches Telegram or customers. Requests, handoffs and files are only shown, not really done.')"
                      :back="route('panel.bots.teach', ['bot' => $bot->uuid])" :back-label="__('Back to Teach')" />

    <x-ui.toolbar>
        <x-ui.tabs :label="__('Who answers')">
            @foreach ($variants as $value => $label)
                <x-ui.tabs.tab wire:key="variant-{{ $value }}" :active="$variant === $value" wire:click="$set('variant', '{{ $value }}')">{{ $label }}</x-ui.tabs.tab>
            @endforeach
        </x-ui.tabs>

        <x-slot:actions>
            <x-ui.button wire:click="restart">{{ __('New conversation') }}</x-ui.button>
        </x-slot:actions>
    </x-ui.toolbar>

    @if ($failure !== null)
        <x-ui.notice kind="danger" :title="__('The bot did not answer.')">{{ $failure }}</x-ui.notice>
    @endif

    <x-ui.card :title="__('Conversation')" :padded="false">
        <x-ui.chat>
            @forelse ($transcript as $line)
                <x-ui.chat.message wire:key="line-{{ $line['id'] }}" :who="$line['role'] === 'bot' ? 'bot' : 'customer'"
                                   :name="$line['role'] === 'bot' ? $bot->name : __('You')">
                    @if ($line['error'])
                        <x-slot:meta>
                            <x-ui.badge color="danger">{{ __('No answer') }}: {{ $line['error'] }}</x-ui.badge>
                        </x-slot:meta>
                    @endif
                    {{ $line['text'] }}
                </x-ui.chat.message>

                @foreach ($line['tools'] as $index => $tool)
                    <x-ui.chat.note wire:key="line-{{ $line['id'] }}-tool-{{ $index }}">
                        <div>
                            {{ __('The bot used:') }} {{ $tool['name'] }}
                            @if ($tool['sandbox'])
                                <x-ui.badge color="warning">{{ __('test mode, not really done') }}</x-ui.badge>
                            @endif
                            @if ($tool['error'])
                                <x-ui.badge color="danger">{{ __('failed') }}</x-ui.badge>
                            @endif
                        </div>
                        <div class="whitespace-pre-wrap">{{ __('Asked with:') }} {{ $tool['input'] }}</div>
                        <details>
                            <summary>{{ __('What it got back') }}</summary>
                            <div class="whitespace-pre-wrap">{{ $tool['output'] }}</div>
                        </details>
                    </x-ui.chat.note>
                @endforeach
            @empty
                <x-ui.empty>{{ __('Write the first message as a customer would.') }}</x-ui.empty>
            @endforelse
        </x-ui.chat>

        <x-ui.chat.composer wire:submit="send" model="message" :label="__('Message to the bot')" :send-label="__('Send')" />

        <x-slot:footer>
            <x-ui.loading wire:loading.inline-flex wire:target="send">{{ __('The bot is answering…') }}</x-ui.loading>
            <span wire:loading.remove wire:target="send" class="text-sm text-muted">{{ __('The answer can take up to a minute.') }}</span>
        </x-slot:footer>
    </x-ui.card>
</div>
