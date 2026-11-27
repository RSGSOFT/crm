{{-- One message of a conversation. who: customer | staff | bot (colour of the left edge and the role label). fromId: the sender's Telegram id. time: when. ticket: a small marker such as "Ticket #12". dimmed: not part of what is being looked at. Slot "meta": anything else for the heading line. --}}
@props(['who' => 'customer', 'name' => null, 'fromId' => null, 'time' => null, 'ticket' => null, 'dimmed' => false])
<div {{ $attributes->class([
    'border-l-4 px-5 py-3',
    'border-l-transparent' => $who === 'customer',
    'border-l-success' => $who === 'staff',
    'border-l-info' => $who === 'bot',
    'bg-ground/60' => $dimmed,
]) }}>
    <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs">
        <span class="font-semibold text-ink">{{ $name }}</span>
        @if ($who === 'bot')
            <x-ui.badge color="info">{{ __('Bot') }}</x-ui.badge>
        @elseif ($who === 'staff')
            <x-ui.badge color="success">{{ __('Our employee') }}</x-ui.badge>
        @endif
        @if ($fromId !== null)
            <span class="font-mono text-muted">from_id {{ $fromId }}</span>
        @endif
        @if ($time !== null)
            <span class="text-muted">{{ $time }}</span>
        @endif
        @if ($ticket !== null)
            <span class="text-muted">{{ $ticket }}</span>
        @endif
        {{ $meta ?? '' }}
    </div>
    <div class="mt-1 text-sm break-words whitespace-pre-wrap">{{ $slot }}</div>
</div>
