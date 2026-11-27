{{-- One choice of x-ui.tabs. A button (wire:click) or, with href, a link. --}}
@props(['active' => false, 'href' => null])
@php
    $classes = [
        'rounded-md px-3 py-1.5 text-sm font-semibold whitespace-nowrap transition-colors',
        'bg-accent-soft text-accent' => $active,
        'text-muted hover:bg-ground hover:text-ink' => ! $active,
    ];
@endphp
@if ($href)
    <a href="{{ $href }}" role="tab" aria-selected="{{ $active ? 'true' : 'false' }}" {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <button type="button" role="tab" aria-selected="{{ $active ? 'true' : 'false' }}" {{ $attributes->class($classes) }}>{{ $slot }}</button>
@endif
