{{-- A segmented switch between two or three views of the same thing (draft / live). Put x-ui.tabs.tab in the slot. --}}
@props(['label' => null])
<div role="tablist" @if ($label) aria-label="{{ $label }}" @endif
     {{ $attributes->class('inline-flex gap-0.5 rounded-control border border-line-strong bg-surface p-0.5') }}>
    {{ $slot }}
</div>
