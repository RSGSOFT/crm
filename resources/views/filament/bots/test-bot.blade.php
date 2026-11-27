<x-filament-panels::page>
    <x-filament::section>
        <x-slot name="heading">{{ __('Who answers') }}</x-slot>
        <x-slot name="description">
            {{ __('Nothing here reaches Telegram or customers. Requests, handoffs and files are only shown, not really done.') }}
        </x-slot>

        <div style="display: flex; gap: 0.75rem; align-items: center; flex-wrap: wrap;">
            <div style="min-width: 18rem;">
                <x-filament::input.wrapper>
                    <x-filament::input.select wire:model.live="variant" aria-label="{{ __('Who answers') }}">
                        @foreach ($this->variants() as $value => $label)
                            <option value="{{ $value }}">{{ $label }}</option>
                        @endforeach
                    </x-filament::input.select>
                </x-filament::input.wrapper>
            </div>

            <x-filament::button color="gray" wire:click="restart">{{ __('New conversation') }}</x-filament::button>
        </div>
    </x-filament::section>

    <x-filament::section>
        <x-slot name="heading">{{ __('Conversation') }}</x-slot>

        <div style="display: flex; flex-direction: column; gap: 1rem;">
            @forelse ($this->transcript() as $line)
                <div>
                    <div style="font-size: 0.75rem; font-weight: 600; opacity: 0.7;">{{ $line['role'] === 'bot' ? __('Bot') : __('You') }}</div>
                    <div style="white-space: pre-wrap; word-break: break-word;">{{ $line['text'] }}</div>
                    @if ($line['error'])
                        <div style="font-size: 0.8125rem; color: #dc2626;">{{ __('No answer') }}: {{ $line['error'] }}</div>
                    @endif
                </div>

                @foreach ($line['tools'] as $tool)
                    <div style="font-size: 0.8125rem; opacity: 0.85; border-inline-start: 3px solid rgba(128, 128, 128, 0.5); padding-inline-start: 0.75rem;">
                        <div>
                            <strong>{{ __('The bot used:') }} {{ $tool['name'] }}</strong>
                            @if ($tool['sandbox'])
                                <x-filament::badge color="warning" style="display: inline-flex;">{{ __('test mode, not really done') }}</x-filament::badge>
                            @endif
                            @if ($tool['error'])
                                <x-filament::badge color="danger" style="display: inline-flex;">{{ __('failed') }}</x-filament::badge>
                            @endif
                        </div>
                        <div style="white-space: pre-wrap; word-break: break-word;">{{ __('Asked with:') }} {{ $tool['input'] }}</div>
                        <details>
                            <summary style="cursor: pointer;">{{ __('What it got back') }}</summary>
                            <div style="white-space: pre-wrap; word-break: break-word;">{{ $tool['output'] }}</div>
                        </details>
                    </div>
                @endforeach
            @empty
                <div style="opacity: 0.7;">{{ __('Write the first message as a customer would.') }}</div>
            @endforelse
        </div>
    </x-filament::section>

    <form wire:submit="send" style="display: flex; flex-direction: column; gap: 0.75rem;">
        <x-filament::input.wrapper>
            <textarea
                wire:model="message"
                rows="3"
                maxlength="4000"
                placeholder="{{ __('Message to the bot') }}"
                aria-label="{{ __('Message to the bot') }}"
                class="fi-input"
                style="display: block; width: 100%; border: 0; background: transparent; padding: 0.5rem 0.75rem;"
            ></textarea>
        </x-filament::input.wrapper>

        <div>
            <x-filament::button type="submit" wire:loading.attr="disabled" wire:target="send">
                <span wire:loading.remove wire:target="send">{{ __('Send') }}</span>
                <span wire:loading wire:target="send">{{ __('The bot is answering…') }}</span>
            </x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
