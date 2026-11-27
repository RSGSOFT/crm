<div class="space-y-6" wire:poll.30s>
    <x-ui.stats>
        <x-ui.stat :label="__('Cron')">
            <x-slot:figure>
                <x-ui.dot :color="$cronAlive ? 'success' : 'danger'" />
                {{ $cronAlive ? __('Working') : __('Not running') }}
            </x-slot:figure>
            {{ $heartbeat ? __('Last start: :when', ['when' => $heartbeat->diffForHumans()]) : __('It has never started. Add the cron line on the server.') }}
        </x-ui.stat>

        <x-ui.stat :label="__('Messages waiting for an answer')" :value="$waitingMessages">
            {{ $oldestWaiting ? __('The oldest: :when', ['when' => \Illuminate\Support\Carbon::parse($oldestWaiting)->diffForHumans()]) : '—' }}
        </x-ui.stat>

        <x-ui.stat :label="__('Jobs in the queue')" :value="$queue['waiting']">
            {{ $queue['oldest'] ? __('The oldest: :when', ['when' => $queue['oldest']->diffForHumans()]) : '—' }}
        </x-ui.stat>

        <x-ui.stat :label="__('Failures')" :value="$queue['failed'] + $failedMessages" :tone="$queue['failed'] + $failedMessages > 0 ? 'danger' : 'default'">
            {{ __('Failed jobs: :jobs. Messages without an answer in 24 hours: :messages.', ['jobs' => $queue['failed'], 'messages' => $failedMessages]) }}
        </x-ui.stat>
    </x-ui.stats>

    <x-ui.card :title="__('Scheduled tasks')" :padded="false">
        <x-ui.table flush :label="__('Scheduled tasks')">
            <x-slot:head>
                <x-ui.table.th>{{ __('Task') }}</x-ui.table.th>
                <x-ui.table.th>{{ __('How often') }}</x-ui.table.th>
                <x-ui.table.th>{{ __('State') }}</x-ui.table.th>
                <x-ui.table.th>{{ __('Last run') }}</x-ui.table.th>
                <x-ui.table.th>{{ __('Took') }}</x-ui.table.th>
            </x-slot:head>

            @foreach ($tasks as $task)
                <x-ui.table.row wire:key="task-{{ $task['name'] }}">
                    <x-ui.table.td>
                        <div class="font-medium">{{ $task['label'] }}</div>
                        <div class="font-mono text-xs text-muted">{{ $task['name'] }}</div>
                    </x-ui.table.td>
                    <x-ui.table.td muted>{{ $task['every'] === 1 ? __('every minute') : __('every :count minutes', ['count' => $task['every']]) }}</x-ui.table.td>
                    <x-ui.table.td>
                        <x-ui.badge :color="match ($task['state']) {
                            'ok' => 'success',
                            'running' => 'info',
                            'failed', 'unfinished' => 'danger',
                            'late' => 'warning',
                            default => 'neutral',
                        }">
                            {{ match ($task['state']) {
                                'ok' => __('Working'),
                                'running' => __('Running now'),
                                'failed' => __('Failed'),
                                'unfinished' => __('Did not finish'),
                                'late' => __('Late'),
                                default => __('Never ran'),
                            } }}
                        </x-ui.badge>
                        @if ($task['state'] === 'failed' && $task['error'])
                            <div class="mt-1 max-w-md text-xs break-words text-danger">{{ $task['error'] }}</div>
                        @elseif ($task['last_failed_at'])
                            <div class="mt-1 max-w-md text-xs break-words text-muted">
                                {{ __('Last failure: :when', ['when' => $task['last_failed_at']->diffForHumans()]) }} · {{ $task['last_error'] }}
                            </div>
                        @endif
                    </x-ui.table.td>
                    <x-ui.table.td muted>{{ $task['started_at']?->diffForHumans() ?? '—' }}</x-ui.table.td>
                    <x-ui.table.td muted numeric>{{ $task['duration_ms'] === null ? '—' : number_format($task['duration_ms'] / 1000, 1).' '.__('s') }}</x-ui.table.td>
                </x-ui.table.row>
            @endforeach
        </x-ui.table>
    </x-ui.card>

    <x-ui.card :title="__('Last failed jobs')" :padded="false">
        @forelse ($queue['failures'] as $failure)
            <div class="border-b border-line px-5 py-3 text-sm last:border-b-0">
                <div class="flex flex-wrap items-center gap-3">
                    <span class="font-mono font-medium">{{ $failure['job'] }}</span>
                    <span class="text-muted">{{ $failure['failed_at']->timezone($timezone)->format('Y-m-d H:i') }}</span>
                </div>
                <div class="mt-1 text-xs break-words text-danger">{{ $failure['error'] }}</div>
            </div>
        @empty
            <x-ui.empty>{{ __('No failed jobs.') }}</x-ui.empty>
        @endforelse
    </x-ui.card>
</div>
