<?php

declare(strict_types=1);

namespace App\Livewire\Panel\Bots;

use App\Models\Bot;
use App\Panel\BotScreens;
use App\Panel\WorkspaceScope;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The bots. They are created from the console or from .env, because that step
 * checks the Telegram token; here they are configured and taught. The token
 * and the webhook secret are never shown.
 */
#[Layout('layouts.panel')]
class Index extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    public function mount(): void
    {
        BotScreens::authorize();
    }

    public function updated(string $property): void
    {
        if ($property === 'search') {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        BotScreens::authorize();

        $search = '%'.addcslashes(trim($this->search), '%_\\').'%';

        $bots = WorkspaceScope::apply(Bot::query())
            ->with(['workspace:id,name', 'currentRelease:id,number'])
            ->when(trim($this->search) !== '', fn (Builder $query) => $query->where(fn (Builder $name) => $name
                ->where('name', 'like', $search)
                ->orWhere('username', 'like', $search)))
            ->orderBy('name')
            ->paginate(25);

        return view('livewire.panel.bots.index', ['bots' => $bots])->title(__('Bots'));
    }
}
