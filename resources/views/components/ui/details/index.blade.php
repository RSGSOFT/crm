{{-- Read-only facts as "name: value". Default: a grid of x-ui.details.item. rows: one fact per line, name on the left (long values). --}}
@props(['rows' => false])
<dl {{ $attributes->class(['text-sm', 'space-y-3' => $rows, 'grid grid-cols-1 gap-x-8 gap-y-4 sm:grid-cols-2 xl:grid-cols-3' => ! $rows]) }}>
    {{ $slot }}
</dl>
