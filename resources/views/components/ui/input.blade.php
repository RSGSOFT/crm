{{-- A one-line text input. block=false keeps its own width (filters); error="key" marks it invalid. --}}
@props(['block' => true, 'error' => null, 'size' => 'md'])
<input {{ $attributes->merge(['type' => 'text'])->class(['ui-control', 'block w-full' => $block, 'py-1.5' => $size === 'sm']) }}
       @if ($error) @error($error) aria-invalid="true" @enderror @endif>
