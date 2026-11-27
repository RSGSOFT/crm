{{-- What a list or a block shows when there is nothing in it. Slot "actions": what to do about it. --}}
@props(['title' => null])
<div {{ $attributes->class('px-5 py-8 text-center text-sm text-muted') }}>
    @if ($title)
        <p class="mb-1 font-semibold text-ink">{{ $title }}</p>
    @endif
    <p>{{ $slot }}</p>
    @isset($actions)
        <div class="mt-4 flex flex-wrap justify-center gap-2">{{ $actions }}</div>
    @endisset
</div>
