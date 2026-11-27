{{-- "Back to the list" above a page. --}}
@props(['href'])
<a href="{{ $href }}" {{ $attributes->class('inline-flex items-center gap-1 text-sm font-medium text-accent hover:underline') }}>
    <x-heroicon-m-arrow-left class="size-4" aria-hidden="true" />
    {{ $slot }}
</a>
