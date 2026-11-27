{{-- The summary block above a page or a table: a grid of x-ui.stat. --}}
<div {{ $attributes->class('grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4') }}>
    {{ $slot }}
</div>
