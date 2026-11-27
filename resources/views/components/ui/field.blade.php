{{-- A label, the control (slot), a hint and the validation error of one form field. --}}
@props(['label' => null, 'for' => null, 'error' => null, 'hint' => null, 'required' => false])
<div {{ $attributes->class('text-sm') }}>
    @if ($label)
        <label @if ($for) for="{{ $for }}" @endif class="mb-1 block font-medium">
            {{ $label }}@if ($required)<span class="text-danger" aria-hidden="true"> *</span>@endif
        </label>
    @endif

    {{ $slot }}

    @if ($hint)
        <p class="mt-1 text-xs text-muted">{{ $hint }}</p>
    @endif

    @if ($error)
        @error($error)
            <p class="mt-1 text-sm text-danger" role="alert">{{ $message }}</p>
        @enderror
    @endif
</div>
