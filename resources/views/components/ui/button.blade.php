{{-- A button or a link that looks like one. variant: primary | secondary | danger | ghost. size: sm | md | lg. --}}
@props(['variant' => 'secondary', 'size' => 'md', 'href' => null, 'type' => 'button', 'confirm' => null])
@php
    $classes = [
        'inline-flex items-center justify-center gap-2 rounded-control font-semibold whitespace-nowrap transition-colors',
        'disabled:cursor-not-allowed disabled:opacity-60',
        'px-3 py-1.5 text-sm' => $size === 'sm',
        'px-4 py-2 text-sm' => $size === 'md',
        'px-6 py-3 text-base' => $size === 'lg',
        'bg-accent text-white hover:bg-accent-strong' => $variant === 'primary',
        'border border-line-strong bg-surface text-ink hover:bg-ground' => $variant === 'secondary',
        'border border-danger/40 bg-surface text-danger hover:bg-danger-soft' => $variant === 'danger',
        'text-muted hover:bg-ground hover:text-ink' => $variant === 'ghost',
    ];
@endphp
@if ($href)
    <a href="{{ $href }}" {{ $attributes->class($classes) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" @if ($confirm) wire:confirm="{{ $confirm }}" @endif wire:loading.attr="disabled" {{ $attributes->class($classes) }}>{{ $slot }}</button>
@endif
