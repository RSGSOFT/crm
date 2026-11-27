{{-- The row above a table: search and filters on the left, action buttons on the right. --}}
<div {{ $attributes->class('flex flex-wrap items-center gap-3') }}>
    {{ $slot }}
    @isset($actions)
        <div class="ml-auto flex flex-wrap items-center gap-2">{{ $actions }}</div>
    @endisset
</div>
