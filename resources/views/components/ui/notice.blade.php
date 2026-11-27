{{-- A message to the person. kind: success | info | warning | danger. With a title and reasons it is the "blocked" callout. --}}
@props(['kind' => 'success', 'title' => null, 'reasons' => []])
<div role="{{ in_array($kind, ['danger', 'warning'], true) ? 'alert' : 'status' }}" {{ $attributes->class([
    'rounded-control border px-4 py-3 text-sm',
    'border-success/20 bg-success-soft text-success' => $kind === 'success',
    'border-info/20 bg-info-soft text-info' => $kind === 'info',
    'border-warning/20 bg-warning-soft text-warning' => $kind === 'warning',
    'border-danger/20 bg-danger-soft text-danger' => $kind === 'danger',
]) }}>
    @if ($title)
        <p class="font-semibold">{{ $title }}</p>
    @endif

    @if ($slot->isNotEmpty())
        <div @class(['font-medium' => ! $title, 'mt-1' => $title])>{{ $slot }}</div>
    @endif

    @if ($reasons !== [])
        <ul class="mt-2 list-disc space-y-1 pl-5">
            @foreach ($reasons as $reason)
                <li>{{ $reason }}</li>
            @endforeach
        </ul>
    @endif
</div>
