{{-- A table. Slot "head": x-ui.table.th cells; slot: x-ui.table.row rows. flush puts it inside a card without its own border. --}}
@props(['flush' => false, 'label' => null])
<div {{ $attributes->class(['overflow-x-auto', 'rounded-card border border-line bg-surface' => ! $flush]) }}>
    <table class="w-full text-left text-sm" @if ($label) aria-label="{{ $label }}" @endif>
        @isset($head)
            <thead class="border-b border-line bg-ground text-xs tracking-wide text-muted uppercase">
                <tr>{{ $head }}</tr>
            </thead>
        @endisset
        <tbody class="divide-y divide-line">
            {{ $slot }}
        </tbody>
    </table>
</div>
