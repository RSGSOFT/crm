{{-- One row of a repeater: its fields in the slot and a remove button. remove is the Livewire call, e.g. "removeLocation(0)". --}}
@props(['remove', 'removeLabel'])
<div {{ $attributes->class('flex items-start gap-3 rounded-control border border-line bg-ground/60 p-3') }}>
    <div class="grid min-w-0 flex-1 grid-cols-1 gap-3 sm:grid-cols-2">
        {{ $slot }}
    </div>
    <button type="button" wire:click="{{ $remove }}" aria-label="{{ $removeLabel }}" title="{{ $removeLabel }}"
            class="rounded-control p-2 text-muted hover:bg-danger-soft hover:text-danger">
        <x-heroicon-m-x-mark class="size-5" aria-hidden="true" />
    </button>
</div>
