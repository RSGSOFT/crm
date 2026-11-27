{{-- One line of the side menu. --}}
@props(['href', 'icon', 'active' => false, 'badge' => null])
<a href="{{ $href }}" @if ($active) aria-current="page" @endif
   @class([
       'flex items-center gap-3 rounded-control px-3 py-2 text-sm font-medium',
       'bg-white/10 text-white' => $active,
       'hover:bg-white/5 hover:text-white' => ! $active,
   ])>
    <x-dynamic-component :component="'heroicon-o-'.$icon" class="size-5 shrink-0" aria-hidden="true" />
    <span class="min-w-0 flex-1 truncate">{{ $slot }}</span>
    @if ($badge)
        <span class="rounded-full bg-accent px-2 py-0.5 text-xs font-semibold text-white tabular-nums">{{ $badge }}</span>
    @endif
</a>
