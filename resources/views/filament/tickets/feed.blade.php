@php
    /** @var \App\Models\ConversationCase $ticket */
    $ticket = $getRecord();
    $messages = $ticket->messages()->with('contact')->orderBy('id')->limit(300)->get();
    $timezone = (string) config('bots.timezone');
@endphp

<div style="display: flex; flex-direction: column; gap: 1rem;">
    @forelse ($messages as $message)
        @php
            $isBot = $message->role === \App\Enums\MessageRole::Assistant;
            $isStaff = ! $isBot && $message->contact?->isStaff();
        @endphp
        <div style="border-inline-start: 3px solid {{ $isBot ? '#0ea5e9' : ($isStaff ? '#16a34a' : 'rgba(128, 128, 128, 0.5)') }}; padding-inline-start: 0.75rem;">
            <div style="font-size: 0.75rem; opacity: 0.75;">
                <strong>{{ $isBot ? __('Bot') : ($message->contact?->displayName() ?? '—') }}</strong>
                @if ($isStaff)
                    · {{ __('Our employee') }}
                @endif
                · {{ $message->created_at?->timezone($timezone)->format('Y-m-d H:i') }}
            </div>
            <div style="white-space: pre-wrap; word-break: break-word;">{{ $message->displayText() }}</div>
        </div>
    @empty
        <div style="opacity: 0.7;">{{ __('No messages.') }}</div>
    @endforelse
</div>
