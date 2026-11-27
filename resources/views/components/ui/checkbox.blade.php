{{-- A tick box with its label and an optional description under it. --}}
@props(['label' => null, 'description' => null])
<label class="flex items-start gap-2 text-sm">
    <input type="checkbox" {{ $attributes->class('ui-check mt-0.5') }}>
    <span class="min-w-0">
        <span @class(['font-medium' => $description])>{{ $label ?? $slot }}</span>
        @if ($description)
            <span class="block text-xs text-muted">{{ $description }}</span>
        @endif
    </span>
</label>
