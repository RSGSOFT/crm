{{-- One number with its name. Slot: a line under the number. Slot "figure": words in place of the number. tone="danger" paints it red. --}}
@props(['label', 'value' => null, 'tone' => 'default'])
<div {{ $attributes->class('rounded-card border border-line bg-surface p-5') }}>
    <div class="text-sm text-muted">{{ $label }}</div>
    @isset($figure)
        <div class="mt-2 flex items-center gap-2 text-lg font-semibold">{{ $figure }}</div>
    @else
        <div @class(['mt-2 text-3xl font-semibold tabular-nums', 'text-danger' => $tone === 'danger'])>{{ $value }}</div>
    @endisset
    @if ($slot->isNotEmpty())
        <div class="mt-1 text-sm text-muted">{{ $slot }}</div>
    @endif
</div>
