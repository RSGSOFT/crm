{{-- A window over the page for one decision that cannot wait. Render it only while it is open (@if). close: the Livewire method for Escape and the cross. Slot "footer": the buttons. --}}
@props(['title', 'description' => null, 'close' => null])
<div class="fixed inset-0 z-50 flex items-start justify-center overflow-y-auto bg-navy/60 p-4 sm:p-8"
     @if ($close) wire:keydown.escape.window="{{ $close }}" @endif>
    <section role="dialog" aria-modal="true" aria-label="{{ $title }}"
             {{ $attributes->class('w-full max-w-3xl rounded-card border border-line bg-surface shadow-xl') }}>
        <header class="flex items-start gap-3 border-b border-line px-5 py-4">
            <div class="min-w-0 flex-1">
                <h2 class="text-base font-semibold text-ink">{{ $title }}</h2>
                @if ($description)
                    <p class="mt-1 text-sm text-muted">{{ $description }}</p>
                @endif
            </div>
            @if ($close)
                <x-ui.button variant="ghost" size="sm" wire:click="{{ $close }}" aria-label="{{ __('Close') }}">✕</x-ui.button>
            @endif
        </header>

        <div class="px-5 py-4">{{ $slot }}</div>

        @isset($footer)
            <footer class="flex flex-wrap items-center gap-3 border-t border-line px-5 py-4">{{ $footer }}</footer>
        @endisset
    </section>
</div>
