{{-- "Working on it". Show it with wire:loading.inline-flex (and wire:target) on the component. --}}
<span role="status" {{ $attributes->class('inline-flex items-center gap-2 text-sm text-muted') }}>
    <svg class="size-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
        <circle cx="12" cy="12" r="9" stroke="currentColor" stroke-width="3" class="opacity-25" />
        <path d="M21 12a9 9 0 0 0-9-9" stroke="currentColor" stroke-width="3" stroke-linecap="round" />
    </svg>
    {{ $slot->isEmpty() ? __('Loading…') : $slot }}
</span>
