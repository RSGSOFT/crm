<div class="space-y-4">
    @if (session('notice'))
        <x-ui.notice>{{ session('notice') }}</x-ui.notice>
    @endif

    <x-ui.toolbar>
        <x-ui.input type="search" :block="false" class="w-full sm:w-64" wire:model.live.debounce.400ms="search"
                    placeholder="{{ __('Search by question') }}" aria-label="{{ __('Search by question') }}" />

        <x-ui.select :block="false" wire:model.live="bot" aria-label="{{ __('Bot') }}">
            <option value="">{{ __('Any bot') }}</option>
            @foreach ($bots as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
        </x-ui.select>

        @if ($canCreate)
            <x-slot:actions>
                <x-ui.button variant="primary" :href="route('panel.questions.create')">
                    <x-heroicon-m-plus class="size-4" aria-hidden="true" />
                    {{ __('Add a question') }}
                </x-ui.button>
            </x-slot:actions>
        @endif
    </x-ui.toolbar>

    <x-ui.table :label="__('Test questions')">
        <x-slot:head>
            <x-ui.table.th>{{ __('Question') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('The customer writes') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Bot') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Critical') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('In use') }}</x-ui.table.th>
            <x-ui.table.th></x-ui.table.th>
        </x-slot:head>

        @forelse ($questions as $question)
            @php($canChange = \App\Panel\WorkspaceScope::canTeach($question->workspace_id))
            <x-ui.table.row hover wire:key="question-{{ $question->id }}">
                <x-ui.table.td class="max-w-xs font-medium break-words">
                    @if ($canChange)
                        <x-ui.link href="{{ route('panel.questions.edit', ['record' => $question->id]) }}">{{ $question->title }}</x-ui.link>
                    @else
                        {{ $question->title }}
                    @endif
                </x-ui.table.td>
                <x-ui.table.td class="max-w-md break-words">{{ \Illuminate\Support\Str::limit((string) $question->question, 80) }}</x-ui.table.td>
                <x-ui.table.td>{{ $question->bot?->name ?? '—' }}</x-ui.table.td>
                <x-ui.table.td>
                    <x-ui.badge :color="$question->is_critical ? 'danger' : 'neutral'">{{ $question->is_critical ? __('Yes') : __('No') }}</x-ui.badge>
                </x-ui.table.td>
                <x-ui.table.td>
                    <x-ui.badge :color="$question->is_active ? 'success' : 'neutral'">{{ $question->is_active ? __('Yes') : __('No') }}</x-ui.badge>
                </x-ui.table.td>
                <x-ui.table.td actions>
                    @if ($canChange)
                        <x-ui.button size="sm" :href="route('panel.questions.edit', ['record' => $question->id])">{{ __('Edit') }}</x-ui.button>
                    @endif
                </x-ui.table.td>
            </x-ui.table.row>
        @empty
            <x-ui.table.empty colspan="6">{{ trim($search) === '' && $bot === '' ? __('No test questions yet.') : __('No questions match.') }}</x-ui.table.empty>
        @endforelse
    </x-ui.table>

    <x-ui.pagination :paginator="$questions" />
</div>
