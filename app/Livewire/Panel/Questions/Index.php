<?php

declare(strict_types=1);

namespace App\Livewire\Panel\Questions;

use App\Models\EvalCase;
use App\Panel\BotScreens;
use App\Panel\WorkspaceScope;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The test questions of the bots: what a customer writes and what a good
 * answer must contain. A check runs them on the live bot and on the draft.
 *
 * A question is never deleted, only switched off, so earlier checks stay readable.
 */
#[Layout('layouts.panel')]
class Index extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $bot = '';

    public function mount(): void
    {
        BotScreens::authorize();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'bot'], true)) {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        BotScreens::authorize();

        $search = '%'.addcslashes(trim($this->search), '%_\\').'%';

        $questions = WorkspaceScope::apply(EvalCase::query())
            ->with('bot:id,name')
            ->when(ctype_digit($this->bot), fn (Builder $query) => $query->where('bot_id', (int) $this->bot))
            ->when(trim($this->search) !== '', fn (Builder $query) => $query->where(fn (Builder $text) => $text
                ->where('title', 'like', $search)
                ->orWhere('question', 'like', $search)))
            ->orderByDesc('id')
            ->paginate(25);

        return view('livewire.panel.questions.index', [
            'questions' => $questions,
            'bots' => BotScreens::visible(),
            'canCreate' => BotScreens::teachable() !== [],
        ])->title(__('Test questions'));
    }
}
