{{-- A column heading. For the column of row actions pass no text: it gets a hidden label. --}}
<th scope="col" {{ $attributes->class('px-4 py-3 font-semibold') }}>
    @if ($slot->isEmpty())
        <span class="sr-only">{{ __('Actions') }}</span>
    @else
        {{ $slot }}
    @endif
</th>
