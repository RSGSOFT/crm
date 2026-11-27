<?php

declare(strict_types=1);

namespace App\Livewire\Panel\Checks;

use App\Models\EvalRun;
use App\Panel\BotScreens;
use App\Panel\WorkspaceScope;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The checks of the test questions. A check is started from a bot's Teach page
 * and only read here.
 */
#[Layout('layouts.panel')]
class Index extends Component
{
    use WithPagination;

    #[Url]
    public string $bot = '';

    public function mount(): void
    {
        BotScreens::authorize();
    }

    public function updated(string $property): void
    {
        if ($property === 'bot') {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        BotScreens::authorize();

        $checks = WorkspaceScope::apply(EvalRun::query())
            ->with('bot:id,name')
            ->when(ctype_digit($this->bot), fn (Builder $query) => $query->where('bot_id', (int) $this->bot))
            ->orderByDesc('id')
            ->paginate(25);

        return view('livewire.panel.checks.index', [
            'checks' => $checks,
            'bots' => BotScreens::visible(),
        ])->title(__('Checks'));
    }
}
