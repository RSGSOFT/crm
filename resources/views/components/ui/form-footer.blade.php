{{-- The bottom of a form: the primary button first, then the secondary ones. --}}
<div {{ $attributes->class('flex flex-wrap items-center gap-3 border-t border-line pt-5') }}>
    {{ $slot }}
</div>
