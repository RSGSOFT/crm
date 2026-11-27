<?php

declare(strict_types=1);

namespace App\Livewire\Panel\Checks;

use App\Enums\BotVariant;
use App\Enums\EvalVerdict;
use App\Models\EvalResult;
use App\Models\EvalRun;
use App\Panel\BotScreens;
use App\Panel\CheckPresenter;
use App\Panel\WorkspaceScope;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * One check: its result and every answer with the verdict of the checker
 * model. A teacher can say whether a verdict is right; that shows how far the
 * checker can be trusted and does not change the check or the publish block.
 */
#[Layout('layouts.panel')]
class Show extends Component
{
    use WithPagination;

    #[Locked]
    public int $checkId;

    #[Url]
    public string $variant = '';

    #[Url]
    public string $verdict = '';

    public function mount(int $check): void
    {
        $this->checkId = $check;
        $this->run();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['variant', 'verdict'], true)) {
            $this->resetPage();
        }
    }

    public function markRight(int $resultId): void
    {
        $this->mark($resultId, agrees: true);
    }

    public function markWrong(int $resultId): void
    {
        $this->mark($resultId, agrees: false);
    }

    public function render(): View
    {
        $run = $this->run();

        $results = $run->results()
            ->with('case:id,title,question')
            ->when(BotVariant::tryFrom($this->variant) !== null, fn (Builder $query) => $query->where('variant', $this->variant))
            ->when(in_array(EvalVerdict::tryFrom($this->verdict), [EvalVerdict::Pass, EvalVerdict::Fail, EvalVerdict::Error], true), fn (Builder $query) => $query->where('verdict', $this->verdict))
            ->orderBy('eval_case_id')
            ->orderBy('id')
            ->paginate(25);

        return view('livewire.panel.checks.show', [
            'run' => $run,
            'results' => $results,
            'over' => $run->status->isOver(),
            'headline' => CheckPresenter::headline($run),
            'blockers' => CheckPresenter::blockers($run),
            'fixed' => CheckPresenter::fixed($run),
            'stale' => CheckPresenter::isStale($run),
            'agreement' => CheckPresenter::agreement($run),
            'canTeach' => $run->bot !== null && WorkspaceScope::canTeach($run->bot->workspace_id),
            'canMark' => WorkspaceScope::canTeach($run->workspace_id),
            'variants' => [
                BotVariant::Draft->value => BotVariant::Draft->label(),
                BotVariant::Live->value => BotVariant::Live->label(),
            ],
            'verdicts' => [
                EvalVerdict::Pass->value => EvalVerdict::Pass->label(),
                EvalVerdict::Fail->value => EvalVerdict::Fail->label(),
                EvalVerdict::Error->value => EvalVerdict::Error->label(),
            ],
            'timezone' => (string) config('bots.timezone'),
        ])->title(__('Checks'));
    }

    /**
     * Records the teacher's own verdict. It does not change the check or the publish block.
     */
    private function mark(int $resultId, bool $agrees): void
    {
        /** @var EvalResult $result */
        $result = $this->run()->results()->findOrFail($resultId);

        abort_unless(
            in_array($result->verdict, [EvalVerdict::Pass, EvalVerdict::Fail], true) && WorkspaceScope::canTeach($result->workspace_id),
            403,
        );

        $opposite = $result->verdict === EvalVerdict::Pass ? EvalVerdict::Fail : EvalVerdict::Pass;

        $result->update(['teacher_verdict' => $agrees ? $result->verdict : $opposite]);
    }

    /**
     * A check of another workspace does not exist for this person.
     */
    private function run(): EvalRun
    {
        BotScreens::authorize();

        return WorkspaceScope::apply(EvalRun::query())->with(['bot', 'starter:id,name'])->findOrFail($this->checkId);
    }
}
