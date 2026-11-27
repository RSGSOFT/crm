{{-- A select. Options go in the slot. block=false keeps its own width (filters, table rows). --}}
@props(['block' => true, 'error' => null, 'size' => 'md'])
<select {{ $attributes->class(['ui-control', 'block w-full' => $block, 'py-1.5' => $size === 'sm']) }}
        @if ($error) @error($error) aria-invalid="true" @enderror @endif>
    {{ $slot }}
</select>
