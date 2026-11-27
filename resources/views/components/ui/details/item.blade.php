{{-- One fact of x-ui.details. Classes given to it go to the value. --}}
@aware(['rows' => false])
@props(['label'])
<div @class(['md:grid md:grid-cols-[16rem_1fr] md:gap-x-6' => $rows])>
    <dt class="text-muted">{{ $label }}</dt>
    <dd {{ $attributes->class(['mt-0.5 font-medium' => ! $rows]) }}>{{ $slot }}</dd>
</div>
