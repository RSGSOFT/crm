{{-- A small label for a state. color: neutral | accent | success | warning | danger | info. --}}
@props(['color' => 'neutral'])
<span {{ $attributes->class([
    'inline-flex items-center gap-1 rounded-full px-2.5 py-0.5 text-xs font-semibold whitespace-nowrap',
    'bg-slate-100 text-slate-700' => $color === 'neutral',
    'bg-accent-soft text-accent' => $color === 'accent',
    'bg-success-soft text-success' => $color === 'success',
    'bg-warning-soft text-warning' => $color === 'warning',
    'bg-danger-soft text-danger' => $color === 'danger',
    'bg-info-soft text-info' => $color === 'info',
]) }}>{{ $slot }}</span>
