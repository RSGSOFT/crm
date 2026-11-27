{{-- A table cell. muted: secondary text; numeric: aligned digits; actions: the buttons of the row, on the right. --}}
@props(['muted' => false, 'numeric' => false, 'actions' => false])
<td {{ $attributes->class(['px-4 py-3', 'text-muted' => $muted, 'tabular-nums' => $numeric, 'text-right whitespace-nowrap' => $actions]) }}>
    {{ $slot }}
</td>
