<div class="max-w-4xl space-y-6">
    @if ($notice)
        <x-ui.notice :kind="$notice['kind'] === 'success' ? 'success' : 'danger'">{{ $notice['text'] }}</x-ui.notice>
    @endif

    @forelse ($rows as $row)
        <x-ui.card :title="$row['name'].' · @'.$row['username']">
            <x-slot:actions>
                @if ($row['state'] === 'on')
                    <x-ui.badge color="success">{{ __('Connected') }}</x-ui.badge>
                @elseif ($row['state'] === 'off')
                    <x-ui.badge color="danger">{{ __('Not connected') }}</x-ui.badge>
                @elseif ($row['state'] === 'elsewhere')
                    <x-ui.badge color="warning">{{ __('Connected to another address') }}</x-ui.badge>
                @else
                    <x-ui.badge>{{ __('Telegram did not answer') }}</x-ui.badge>
                @endif

                @if ($row['state'] === 'on' && ! $row['buttons'])
                    <x-ui.badge color="warning">{{ __('Buttons are not delivered: connect again') }}</x-ui.badge>
                @endif
            </x-slot:actions>

            <div class="space-y-5">
                <x-ui.details rows>
                    <x-ui.details.item :label="__('Address of this site for Telegram')" class="font-mono break-all">{{ $row['expected'] }}</x-ui.details.item>

                    <x-ui.details.item :label="__('Where Telegram sends messages now')" class="font-mono break-all">{{ $row['current'] ?? '—' }}</x-ui.details.item>

                    <x-ui.details.item :label="__('Messages waiting at Telegram')">{{ $row['pending'] ?? '—' }}</x-ui.details.item>

                    @if ($row['last_error'])
                        <x-ui.details.item :label="__('Last delivery error')" class="text-danger">{{ $row['last_error'] }} · {{ $row['last_error_at'] }}</x-ui.details.item>
                    @endif

                    @if ($row['problem'])
                        <x-ui.details.item :label="__('Problem')" class="text-danger">{{ $row['problem'] }}</x-ui.details.item>
                    @endif
                </x-ui.details>

                @unless ($row['secure'])
                    <x-ui.notice kind="danger">{{ __('Telegram accepts only https addresses. Set APP_URL in .env to the public https address of this site.') }}</x-ui.notice>
                @endunless

                <div class="flex flex-wrap gap-3">
                    <x-ui.button variant="primary" wire:click="connect({{ $row['id'] }})">
                        {{ $row['state'] === 'on' ? __('Connect again') : __('Connect') }}
                    </x-ui.button>
                    <x-ui.button wire:click="check">{{ __('Check now') }}</x-ui.button>
                    @if ($row['current'])
                        <x-ui.button variant="danger" wire:click="disconnect({{ $row['id'] }})"
                                     :confirm="__('Disconnect the bot? It will receive no messages until it is connected again.')">
                            {{ __('Disconnect') }}
                        </x-ui.button>
                    @endif
                </div>
            </div>
        </x-ui.card>
    @empty
        <x-ui.card :padded="false">
            <x-ui.empty>{{ __('There is no bot yet. Put the token from @BotFather into TELEGRAM_BOT_TOKEN in .env and run: php artisan db:seed --force') }}</x-ui.empty>
        </x-ui.card>
    @endforelse
</div>
