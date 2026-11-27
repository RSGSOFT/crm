{{-- The language buttons. tone: light (on white) | dark (on navy). --}}
@props(['tone' => 'light'])
<div role="group" aria-label="{{ __('Language') }}" {{ $attributes->class('flex items-center gap-1 text-sm') }}>
    @foreach ((array) config('bots.admin.locales') as $locale => $name)
        @php($current = app()->getLocale() === $locale)
        <form method="POST" action="{{ route('panel.locale', ['locale' => $locale]) }}">
            @csrf
            <button type="submit" title="{{ $name }}" aria-label="{{ $name }}" @if ($current) aria-current="true" @endif
                    @class([
                        'rounded-md px-2 py-1 font-medium uppercase',
                        'bg-navy text-white' => $current && $tone === 'light',
                        'text-muted hover:bg-ground hover:text-ink' => ! $current && $tone === 'light',
                        'bg-white text-navy' => $current && $tone === 'dark',
                        'text-slate-300 hover:bg-white/10' => ! $current && $tone === 'dark',
                    ])>{{ $locale }}</button>
        </form>
    @endforeach
</div>
