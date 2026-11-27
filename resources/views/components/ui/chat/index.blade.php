{{-- A conversation: x-ui.chat.message and x-ui.chat.note in the slot, oldest first. --}}
<div role="log" {{ $attributes->class('divide-y divide-line') }}>
    {{ $slot }}
</div>
