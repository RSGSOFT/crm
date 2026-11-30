<div class="space-y-4">
    <x-ui.notice kind="info">{{ __('What colleagues asked of the accountant in the accounting group. The bot finds a request, writes it down as a task and reminds the group until the accountant presses "Done" there. Only the accountant closes a task.') }}</x-ui.notice>

    <x-ui.toolbar>
        <x-ui.select :block="false" wire:model.live="status" aria-label="{{ __('Status') }}">
            @foreach ($statuses as $value => $label)
                <option value="{{ $value }}">{{ $label }}</option>
            @endforeach
        </x-ui.select>
    </x-ui.toolbar>

    <x-ui.table :label="__('Tasks')">
        <x-slot:head>
            <x-ui.table.th>#</x-ui.table.th>
            <x-ui.table.th>{{ __('What is asked') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Client') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Asked by') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Asked at') }}</x-ui.table.th>
            <x-ui.table.th>{{ __('Status') }}</x-ui.table.th>
        </x-slot:head>

        @forelse ($tasks as $task)
            <x-ui.table.row wire:key="task-{{ $task->id }}">
                <x-ui.table.td>{{ $task->id }}</x-ui.table.td>
                <x-ui.table.td class="max-w-xl break-words">
                    <x-ui.badge>{{ \App\Models\Task::kindLabel((string) $task->kind) }}</x-ui.badge>
                    <span class="font-medium">{{ $task->title }}</span>
                    @if (filled($task->details))
                        <p class="text-muted">{{ $task->details }}</p>
                    @endif
                </x-ui.table.td>
                <x-ui.table.td class="break-words">{{ $task->clientLabel() !== '' ? $task->clientLabel() : '—' }}</x-ui.table.td>
                <x-ui.table.td class="break-words">{{ $task->requestedBy?->displayName() ?? '—' }}</x-ui.table.td>
                <x-ui.table.td>{{ $task->created_at?->timezone($timezone)->format('d.m.Y H:i') }}</x-ui.table.td>
                <x-ui.table.td>
                    @if ($task->isOpen())
                        <x-ui.badge color="warning">{{ __('Open') }}</x-ui.badge>
                        <p class="text-muted">{{ __('waits :time', ['time' => $task->created_at?->diffForHumans(now(), true)]) }}</p>
                        @if ($task->not_yet_at)
                            <p class="text-muted">{{ __('Accountant: not yet, :time', ['time' => $task->not_yet_at->timezone($timezone)->format('d.m H:i')]) }}</p>
                        @endif
                    @else
                        <x-ui.badge color="success">{{ __('Done') }}</x-ui.badge>
                        <p class="text-muted">{{ $task->done_at?->timezone($timezone)->format('d.m.Y H:i') }}@if ($task->doneBy), {{ $task->doneBy->displayName() }}@endif</p>
                    @endif
                </x-ui.table.td>
            </x-ui.table.row>
        @empty
            <x-ui.table.empty colspan="6">{{ __('No tasks here.') }}</x-ui.table.empty>
        @endforelse
    </x-ui.table>

    <x-ui.pagination :paginator="$tasks" />
</div>
