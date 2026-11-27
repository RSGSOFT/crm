{{-- An on/off switch with its label and an optional description. --}}
@props(['label' => null, 'description' => null])
<label class="flex items-start gap-3 text-sm">
    <input type="checkbox" role="switch" {{ $attributes->class('peer sr-only') }}>
    <span aria-hidden="true"
          class="relative mt-0.5 h-5 w-9 shrink-0 rounded-full bg-slate-400 transition-colors after:absolute after:top-0.5 after:left-0.5 after:size-4 after:rounded-full after:bg-white after:transition-transform peer-checked:bg-accent peer-checked:after:translate-x-4 peer-focus-visible:outline-2 peer-focus-visible:outline-offset-2 peer-focus-visible:outline-accent peer-disabled:opacity-60"></span>
    <span class="min-w-0">
        <span class="font-medium">{{ $label ?? $slot }}</span>
        @if ($description)
            <span class="block text-xs text-muted">{{ $description }}</span>
        @endif
    </span>
</label>
