{{-- A coloured dot next to a word: working / not working. color: success | warning | danger | neutral. --}}
@props(['color' => 'neutral'])
<span aria-hidden="true" {{ $attributes->class([
    'inline-block size-2.5 shrink-0 rounded-full',
    'bg-slate-400' => $color === 'neutral',
    'bg-success' => $color === 'success',
    'bg-warning' => $color === 'warning',
    'bg-danger' => $color === 'danger',
]) }}></span>
