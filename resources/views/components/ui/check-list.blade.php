{{-- A group of tick boxes under one heading. Put x-ui.checkbox items in the slot. inline lays them in a row. --}}
@props(['legend' => null, 'hint' => null, 'inline' => false])
<fieldset {{ $attributes->class('text-sm') }}>
    @if ($legend)
        <legend class="mb-1 font-medium">{{ $legend }}</legend>
    @endif
    @if ($hint)
        <p class="mb-2 text-xs text-muted">{{ $hint }}</p>
    @endif
    <div @class(['flex flex-wrap gap-x-4 gap-y-1' => $inline, 'space-y-3' => ! $inline])>
        {{ $slot }}
    </div>
</fieldset>
