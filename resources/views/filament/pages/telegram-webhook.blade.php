<x-filament-panels::page>
    @forelse ($rows as $row)
        <x-filament::section>
            <x-slot name="heading">{{ $row['name'] }} · {{ '@'.$row['username'] }}</x-slot>

            <div class="flex flex-col gap-4">
                <div class="flex flex-wrap items-center gap-2">
                    @if ($row['state'] === 'on')
                        <x-filament::badge color="success">{{ __('Connected') }}</x-filament::badge>
                    @elseif ($row['state'] === 'off')
                        <x-filament::badge color="danger">{{ __('Not connected') }}</x-filament::badge>
                    @elseif ($row['state'] === 'elsewhere')
                        <x-filament::badge color="warning">{{ __('Connected to another address') }}</x-filament::badge>
                    @else
                        <x-filament::badge color="gray">{{ __('Telegram did not answer') }}</x-filament::badge>
                    @endif

                    @if ($row['state'] === 'on' && ! $row['buttons'])
                        <x-filament::badge color="warning">{{ __('Buttons are not delivered: connect again') }}</x-filament::badge>
                    @endif
                </div>

                <dl class="grid grid-cols-1 gap-x-6 gap-y-3 text-sm md:grid-cols-[14rem_1fr]">
                    <dt class="font-medium opacity-70">{{ __('Address of this site for Telegram') }}</dt>
                    <dd class="break-all font-mono">{{ $row['expected'] }}</dd>

                    <dt class="font-medium opacity-70">{{ __('Where Telegram sends messages now') }}</dt>
                    <dd class="break-all font-mono">{{ $row['current'] ?? '—' }}</dd>

                    <dt class="font-medium opacity-70">{{ __('Messages waiting at Telegram') }}</dt>
                    <dd>{{ $row['pending'] ?? '—' }}</dd>

                    @if ($row['last_error'])
                        <dt class="font-medium opacity-70">{{ __('Last delivery error') }}</dt>
                        <dd class="text-danger-600 dark:text-danger-400">{{ $row['last_error'] }} · {{ $row['last_error_at'] }}</dd>
                    @endif

                    @if ($row['problem'])
                        <dt class="font-medium opacity-70">{{ __('Problem') }}</dt>
                        <dd class="text-danger-600 dark:text-danger-400">{{ $row['problem'] }}</dd>
                    @endif
                </dl>

                @unless ($row['secure'])
                    <p class="text-sm text-danger-600 dark:text-danger-400">
                        {{ __('Telegram accepts only https addresses. Set APP_URL in .env to the public https address of this site.') }}
                    </p>
                @endunless

                <div class="flex flex-wrap gap-3">
                    <x-filament::button wire:click="connect({{ $row['id'] }})" wire:loading.attr="disabled">
                        {{ $row['state'] === 'on' ? __('Connect again') : __('Connect') }}
                    </x-filament::button>
                    <x-filament::button color="gray" wire:click="check" wire:loading.attr="disabled">{{ __('Check now') }}</x-filament::button>
                    @if ($row['current'])
                        <x-filament::button
                            color="danger"
                            outlined
                            wire:click="disconnect({{ $row['id'] }})"
                            wire:confirm="{{ __('Disconnect the bot? It will receive no messages until it is connected again.') }}"
                        >
                            {{ __('Disconnect') }}
                        </x-filament::button>
                    @endif
                </div>
            </div>
        </x-filament::section>
    @empty
        <x-filament::section>
            <p class="text-sm opacity-80">
                {{ __('There is no bot yet. Put the token from @BotFather into TELEGRAM_BOT_TOKEN in .env and run: php artisan db:seed --force') }}
            </p>
        </x-filament::section>
    @endforelse
</x-filament-panels::page>
