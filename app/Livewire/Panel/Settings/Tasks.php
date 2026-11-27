<?php

declare(strict_types=1);

namespace App\Livewire\Panel\Settings;

use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Filament\Support\WorkspaceScope;
use App\Models\Message;
use App\Support\Platform\TaskMonitor;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Settings: is the background work alive? Cron, each scheduled task, the queue
 * and the messages still waiting for an answer. Read only.
 */
#[Layout('layouts.panel')]
class Tasks extends Component
{
    public function mount(): void
    {
        abort_unless(WorkspaceScope::teachableWorkspaces() !== [], 403);
    }

    public function render(TaskMonitor $monitor): View
    {
        $waiting = WorkspaceScope::apply(Message::query())
            ->where('role', MessageRole::User)
            ->whereIn('status', [MessageStatus::Pending, MessageStatus::Processing]);

        return view('livewire.panel.settings.tasks', [
            'heartbeat' => $monitor->heartbeat(),
            'cronAlive' => $monitor->cronIsAlive(),
            'tasks' => $monitor->tasks(),
            'queue' => $monitor->queue(),
            'waitingMessages' => (clone $waiting)->count(),
            'oldestWaiting' => (clone $waiting)->min('created_at'),
            'failedMessages' => WorkspaceScope::apply(Message::query())
                ->where('role', MessageRole::User)
                ->where('status', MessageStatus::Failed)
                ->where('created_at', '>=', now()->subDay())
                ->count(),
            'timezone' => (string) config('bots.timezone'),
        ])->title(__('Background tasks'));
    }
}
