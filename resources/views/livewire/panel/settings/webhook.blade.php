<div class="max-w-4xl space-y-6">
    @if ($notice)
        <div @class(['rounded-lg px-4 py-3 text-sm font-medium', 'bg-emerald-50 text-emerald-800' => $notice['kind'] === 'success', 'bg-red-50 text-red-800' => $notice['kind'] !== 'success'])>
            {{ $notice['text'] }}
        </div>
    @endif

    @forelse ($rows as $row)
        <section class="rounded-xl border border-line bg-white">
            <header class="flex flex-wrap items-center gap-3 border-b border-line px-5 py-4">
                <h2 class="font-semibold">{{ $row['name'] }} · {{ '@'.$row['username'] }}</h2>

                @if ($row['state'] === 'on')
                    <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-xs font-semibold text-emerald-800">{{ __('Connected') }}</span>
                @elseif ($row['state'] === 'off')
                    <span class="rounded-full bg-red-100 px-2.5 py-0.5 text-xs font-semibold text-red-800">{{ __('Not connected') }}</span>
                @elseif ($row['state'] === 'elsewhere')
                    <span class="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-800">{{ __('Connected to another address') }}</span>
                @else
                    <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-xs font-semibold text-slate-700">{{ __('Telegram did not answer') }}</span>
                @endif

                @if ($row['state'] === 'on' && ! $row['buttons'])
                    <span class="rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-semibold text-amber-800">{{ __('Buttons are not delivered: connect again') }}</span>
                @endif
            </header>

            <div class="space-y-5 px-5 py-5">
                <dl class="grid grid-cols-1 gap-x-6 gap-y-3 text-sm md:grid-cols-[16rem_1fr]">
                    <dt class="text-muted">{{ __('Address of this site for Telegram') }}</dt>
                    <dd class="break-all font-mono">{{ $row['expected'] }}</dd>

                    <dt class="text-muted">{{ __('Where Telegram sends messages now') }}</dt>
                    <dd class="break-all font-mono">{{ $row['current'] ?? '—' }}</dd>

                    <dt class="text-muted">{{ __('Messages waiting at Telegram') }}</dt>
                    <dd>{{ $row['pending'] ?? '—' }}</dd>

                    @if ($row['last_error'])
                        <dt class="text-muted">{{ __('Last delivery error') }}</dt>
                        <dd class="text-red-700">{{ $row['last_error'] }} · {{ $row['last_error_at'] }}</dd>
                    @endif

                    @if ($row['problem'])
                        <dt class="text-muted">{{ __('Problem') }}</dt>
                        <dd class="text-red-700">{{ $row['problem'] }}</dd>
                    @endif
                </dl>

                @unless ($row['secure'])
                    <p class="text-sm text-red-700">{{ __('Telegram accepts only https addresses. Set APP_URL in .env to the public https address of this site.') }}</p>
                @endunless

                <div class="flex flex-wrap gap-3">
                    <button type="button" wire:click="connect({{ $row['id'] }})" wire:loading.attr="disabled"
                            class="rounded-lg bg-accent px-4 py-2 text-sm font-semibold text-white hover:bg-accent/90 disabled:opacity-60">
                        {{ $row['state'] === 'on' ? __('Connect again') : __('Connect') }}
                    </button>
                    <button type="button" wire:click="check" wire:loading.attr="disabled"
                            class="rounded-lg border border-line bg-white px-4 py-2 text-sm font-semibold hover:bg-ground disabled:opacity-60">
                        {{ __('Check now') }}
                    </button>
                    @if ($row['current'])
                        <button type="button" wire:click="disconnect({{ $row['id'] }})"
                                wire:confirm="{{ __('Disconnect the bot? It will receive no messages until it is connected again.') }}"
                                class="rounded-lg border border-red-200 bg-white px-4 py-2 text-sm font-semibold text-red-700 hover:bg-red-50">
                            {{ __('Disconnect') }}
                        </button>
                    @endif
                </div>
            </div>
        </section>
    @empty
        <section class="rounded-xl border border-line bg-white px-5 py-8 text-sm text-muted">
            {{ __('There is no bot yet. Put the token from @BotFather into TELEGRAM_BOT_TOKEN in .env and run: php artisan db:seed --force') }}
        </section>
    @endforelse
</div>
