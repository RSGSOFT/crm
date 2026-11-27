{{-- A line between messages that is not a message: a tool the bot called, a system event. --}}
<div {{ $attributes->class('flex items-start gap-2 bg-ground/60 px-5 py-2 font-mono text-xs text-muted') }}>
    <x-heroicon-m-wrench-screwdriver class="mt-0.5 size-3.5 shrink-0" aria-hidden="true" />
    <div class="min-w-0 break-words">{{ $slot }}</div>
</div>
