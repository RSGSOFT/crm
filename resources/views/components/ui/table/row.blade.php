{{-- A table row. hover highlights it (rows that lead somewhere); sub is an opened row under another one (inline form). --}}
@props(['hover' => false, 'sub' => false])
<tr {{ $attributes->class(['align-top', 'hover:bg-ground' => $hover, 'bg-ground' => $sub]) }}>
    {{ $slot }}
</tr>
