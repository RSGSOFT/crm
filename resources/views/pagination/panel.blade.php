{{-- The page numbers of a Livewire list, in the panel's design. Used through x-ui.pagination. --}}
<div>
    @if ($paginator->hasPages())
        @php($name = $paginator->getPageName())
        <nav aria-label="{{ __('Pages') }}" class="flex flex-wrap items-center justify-between gap-3 text-sm">
            <p class="text-muted">
                {{ __('Showing :from–:to of :total', ['from' => $paginator->firstItem(), 'to' => $paginator->lastItem(), 'total' => $paginator->total()]) }}
            </p>

            <div class="flex flex-wrap items-center gap-1">
                @if ($paginator->onFirstPage())
                    <x-ui.button size="sm" disabled>{{ __('Previous') }}</x-ui.button>
                @else
                    <x-ui.button size="sm" wire:click="previousPage('{{ $name }}')" rel="prev">{{ __('Previous') }}</x-ui.button>
                @endif

                @foreach ($elements as $element)
                    @if (is_string($element))
                        <span class="px-2 text-muted" aria-hidden="true">{{ $element }}</span>
                    @endif

                    @if (is_array($element))
                        @foreach ($element as $page => $url)
                            @if ($page == $paginator->currentPage())
                                <span wire:key="paginator-{{ $name }}-page{{ $page }}" aria-current="page"
                                      class="inline-flex items-center justify-center rounded-control bg-accent px-3 py-1.5 text-sm font-semibold text-white tabular-nums">{{ $page }}</span>
                            @else
                                <x-ui.button size="sm" variant="ghost" class="tabular-nums" wire:key="paginator-{{ $name }}-page{{ $page }}"
                                             wire:click="gotoPage({{ $page }}, '{{ $name }}')"
                                             aria-label="{{ __('Page :page', ['page' => $page]) }}">{{ $page }}</x-ui.button>
                            @endif
                        @endforeach
                    @endif
                @endforeach

                @if ($paginator->hasMorePages())
                    <x-ui.button size="sm" wire:click="nextPage('{{ $name }}')" rel="next">{{ __('Next') }}</x-ui.button>
                @else
                    <x-ui.button size="sm" disabled>{{ __('Next') }}</x-ui.button>
                @endif
            </div>
        </nav>
    @endif
</div>
