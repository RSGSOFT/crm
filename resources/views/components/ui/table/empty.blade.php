{{-- The only row of a table with nothing in it. --}}
@props(['colspan'])
<tr>
    <td colspan="{{ $colspan }}" class="px-4 py-10 text-center text-muted">{{ $slot }}</td>
</tr>
