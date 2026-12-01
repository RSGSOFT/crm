<?php

declare(strict_types=1);

namespace App\Livewire\Panel\Tickets;

use App\Crm\TicketPresenter;
use App\Models\TicketReport;
use App\Models\Workspace;
use App\Panel\WorkspaceScope;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The reports of closed tickets: how often the AI's own solution was right, and what knowledge was missing.
 * Read only. For the first month only admins see it (bots.reports.show_to_operators).
 */
#[Layout('layouts.panel')]
class Reports extends Component
{
    use WithPagination;

    private const int DAYS = 30;

    #[Url]
    public string $verdict = '';

    public function updatedVerdict(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $workspaces = self::workspaces();

        abort_if($workspaces === [], 403);

        $reported = fn (): Builder => TicketReport::query()
            ->whereIn('workspace_id', $workspaces)
            ->whereNotNull('report_at')
            ->where('report_at', '>=', now()->subDays(self::DAYS));

        $counts = $reported()->selectRaw('verdict, count(*) as total')->groupBy('verdict')->pluck('total', 'verdict')->map(fn ($n): int => (int) $n)->all();
        $all = array_sum($counts);

        return view('livewire.panel.tickets.reports', [
            'all' => $all,
            'counts' => $counts,
            'share' => fn (string $verdict): string => $all === 0 ? '—' : round(100 * ($counts[$verdict] ?? 0) / $all).'%',
            'verdicts' => array_combine(TicketReport::VERDICTS, array_map(TicketReport::verdictLabel(...), TicketReport::VERDICTS)),
            'reports' => TicketReport::query()
                ->whereIn('workspace_id', $workspaces)
                ->whereNotNull('report_at')
                ->when(in_array($this->verdict, TicketReport::VERDICTS, true), fn (Builder $query) => $query->where('verdict', $this->verdict))
                ->with(['ticket.company', 'ticket.assignee'])
                ->orderByDesc('report_at')
                ->paginate(30),
            'timezone' => (string) config('bots.timezone'),
            'days' => self::DAYS,
        ])->title(__('AI ticket reports'));
    }

    /**
     * Workspaces whose AI reports the person may see.
     *
     * @return list<int>
     */
    public static function workspaces(): array
    {
        return array_values(array_filter(
            array_map('intval', WorkspaceScope::apply(Workspace::query(), 'id')->pluck('id')->all()),
            fn (int $id): bool => TicketPresenter::seesAiReport($id),
        ));
    }
}
