{{-- A repeatable group of fields. Rows (x-ui.repeater.row) go in the slot; add is the Livewire method that adds a row. --}}
@props(['add', 'addLabel', 'empty' => null])
<div {{ $attributes->class('space-y-3') }}>
    @if (! $slot->hasActualContent() && $empty)
        <p class="text-sm text-muted">{{ $empty }}</p>
    @endif

    {{ $slot }}

    <x-ui.button size="sm" wire:click="{{ $add }}">
        <x-heroicon-m-plus class="size-4" aria-hidden="true" />
        {{ $addLabel }}
    </x-ui.button>
</div>
