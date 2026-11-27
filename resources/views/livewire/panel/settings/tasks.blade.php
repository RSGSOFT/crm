<div class="space-y-6" wire:poll.30s>
    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <div class="rounded-xl border border-line bg-white p-5">
            <div class="text-sm text-muted">{{ __('Cron') }}</div>
            <div class="mt-2 flex items-center gap-2 text-lg font-semibold">
                <span @class(['size-2.5 rounded-full', 'bg-emerald-500' => $cronAlive, 'bg-red-500' => ! $cronAlive])></span>
                {{ $cronAlive ? __('Working') : __('Not running') }}
            </div>
            <div class="mt-1 text-sm text-muted">
                {{ $heartbeat ? __('Last start: :when', ['when' => $heartbeat->diffForHumans()]) : __('It has never started. Add the cron line on the server.') }}
            </div>
        </div>

        <div class="rounded-xl border border-line bg-white p-5">
            <div class="text-sm text-muted">{{ __('Messages waiting for an answer') }}</div>
            <div class="mt-2 text-3xl font-semibold tabular-nums">{{ $waitingMessages }}</div>
            <div class="mt-1 text-sm text-muted">
                {{ $oldestWaiting ? __('The oldest: :when', ['when' => \Illuminate\Support\Carbon::parse($oldestWaiting)->diffForHumans()]) : '—' }}
            </div>
        </div>

        <div class="rounded-xl border border-line bg-white p-5">
            <div class="text-sm text-muted">{{ __('Jobs in the queue') }}</div>
            <div class="mt-2 text-3xl font-semibold tabular-nums">{{ $queue['waiting'] }}</div>
            <div class="mt-1 text-sm text-muted">
                {{ $queue['oldest'] ? __('The oldest: :when', ['when' => $queue['oldest']->diffForHumans()]) : '—' }}
            </div>
        </div>

        <div class="rounded-xl border border-line bg-white p-5">
            <div class="text-sm text-muted">{{ __('Failures') }}</div>
            <div @class(['mt-2 text-3xl font-semibold tabular-nums', 'text-red-600' => $queue['failed'] + $failedMessages > 0])>{{ $queue['failed'] + $failedMessages }}</div>
            <div class="mt-1 text-sm text-muted">
                {{ __('Failed jobs: :jobs. Messages without an answer in 24 hours: :messages.', ['jobs' => $queue['failed'], 'messages' => $failedMessages]) }}
            </div>
        </div>
    </div>

    <section class="overflow-x-auto rounded-xl border border-line bg-white">
        <header class="border-b border-line px-5 py-4">
            <h2 class="font-semibold">{{ __('Scheduled tasks') }}</h2>
        </header>

        <table class="w-full text-left text-sm">
            <thead class="border-b border-line bg-ground text-xs uppercase tracking-wide text-muted">
                <tr>
                    <th class="px-5 py-3 font-semibold">{{ __('Task') }}</th>
                    <th class="px-5 py-3 font-semibold">{{ __('How often') }}</th>
                    <th class="px-5 py-3 font-semibold">{{ __('State') }}</th>
                    <th class="px-5 py-3 font-semibold">{{ __('Last run') }}</th>
                    <th class="px-5 py-3 font-semibold">{{ __('Took') }}</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-line">
                @foreach ($tasks as $task)
                    <tr wire:key="task-{{ $task['name'] }}">
                        <td class="px-5 py-3">
                            <div class="font-medium">{{ $task['label'] }}</div>
                            <div class="font-mono text-xs text-muted">{{ $task['name'] }}</div>
                        </td>
                        <td class="px-5 py-3 text-muted">{{ $task['every'] === 1 ? __('every minute') : __('every :count minutes', ['count' => $task['every']]) }}</td>
                        <td class="px-5 py-3">
                            <span @class(['rounded-full px-2.5 py-0.5 text-xs font-semibold',
                                'bg-emerald-100 text-emerald-800' => $task['state'] === 'ok',
                                'bg-sky-100 text-sky-800' => $task['state'] === 'running',
                                'bg-red-100 text-red-800' => in_array($task['state'], ['failed', 'unfinished'], true),
                                'bg-amber-100 text-amber-800' => $task['state'] === 'late',
                                'bg-slate-100 text-slate-700' => $task['state'] === 'never'])>
                                {{ match ($task['state']) {
                                    'ok' => __('Working'),
                                    'running' => __('Running now'),
                                    'failed' => __('Failed'),
                                    'unfinished' => __('Did not finish'),
                                    'late' => __('Late'),
                                    default => __('Never ran'),
                                } }}
                            </span>
                            @if ($task['state'] === 'failed' && $task['error'])
                                <div class="mt-1 max-w-md break-words text-xs text-red-700">{{ $task['error'] }}</div>
                            @elseif ($task['last_failed_at'])
                                <div class="mt-1 max-w-md break-words text-xs text-muted">
                                    {{ __('Last failure: :when', ['when' => $task['last_failed_at']->diffForHumans()]) }} · {{ $task['last_error'] }}
                                </div>
                            @endif
                        </td>
                        <td class="px-5 py-3 text-muted">{{ $task['started_at']?->diffForHumans() ?? '—' }}</td>
                        <td class="px-5 py-3 tabular-nums text-muted">{{ $task['duration_ms'] === null ? '—' : number_format($task['duration_ms'] / 1000, 1).' '.__('s') }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>

    <section class="rounded-xl border border-line bg-white">
        <header class="border-b border-line px-5 py-4">
            <h2 class="font-semibold">{{ __('Last failed jobs') }}</h2>
        </header>

        @forelse ($queue['failures'] as $failure)
            <div class="border-b border-line px-5 py-3 text-sm last:border-b-0">
                <div class="flex flex-wrap items-center gap-3">
                    <span class="font-mono font-medium">{{ $failure['job'] }}</span>
                    <span class="text-muted">{{ $failure['failed_at']->timezone($timezone)->format('Y-m-d H:i') }}</span>
                </div>
                <div class="mt-1 break-words text-xs text-red-700">{{ $failure['error'] }}</div>
            </div>
        @empty
            <p class="px-5 py-8 text-center text-sm text-muted">{{ __('No failed jobs.') }}</p>
        @endforelse
    </section>
</div>
