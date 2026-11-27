{{-- The top of a page inside a section: back link, title, subtitle, and action buttons on the right. --}}
@props(['title' => null, 'subtitle' => null, 'back' => null, 'backLabel' => null])
<div {{ $attributes->class('space-y-3') }}>
    @if ($back)
        <x-ui.back-link :href="$back">{{ $backLabel }}</x-ui.back-link>
    @endif

    @if ($title !== null || isset($actions))
        <div class="flex flex-wrap items-start gap-4">
            <div class="min-w-0 flex-1">
                <h2 class="text-xl font-semibold break-words">{{ $title }}</h2>
                @if ($subtitle)
                    <p class="mt-1 text-sm text-muted">{{ $subtitle }}</p>
                @endif
            </div>
            @isset($actions)
                <div class="flex flex-wrap items-center gap-2">{{ $actions }}</div>
            @endisset
        </div>
    @endif
</div>
