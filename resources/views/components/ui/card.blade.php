{{-- A white block with an optional header (title, description, actions) and footer. --}}
@props(['title' => null, 'description' => null, 'padded' => true])
<section {{ $attributes->class('rounded-card border border-line bg-surface') }}>
    @if ($title !== null || isset($actions))
        <header class="flex flex-wrap items-center gap-3 border-b border-line px-5 py-4">
            <div class="min-w-0 flex-1">
                <h2 class="truncate font-semibold">{{ $title }}</h2>
                @if ($description)
                    <p class="mt-1 text-sm text-muted">{{ $description }}</p>
                @endif
            </div>
            {{ $actions ?? '' }}
        </header>
    @endif

    <div @class(['px-5 py-5' => $padded])>
        {{ $slot }}
    </div>

    @isset($footer)
        <footer class="flex flex-wrap items-center gap-3 border-t border-line px-5 py-4">{{ $footer }}</footer>
    @endisset
</section>
