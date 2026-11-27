<?php

declare(strict_types=1);

namespace App\Evals;

use App\Enums\BotVariant;
use App\Enums\EvalVerdict;
use App\Models\EvalRun;

/**
 * A check of the test questions in the words a teacher reads:
 * how many are good, which got worse, which were fixed.
 */
final readonly class RunSummary
{
    /**
     * @param  list<string>  $worse  questions the live bot answers well and the draft does not
     * @param  list<string>  $fixed  questions the draft answers well and the live bot does not
     * @param  list<string>  $criticalFailed  critical questions the checked variant does not answer well
     */
    public function __construct(
        public bool $hasDraft,
        public int $total,
        public int $livePassed,
        public int $draftPassed,
        public int $noAnswer,
        public array $worse,
        public array $fixed,
        public array $criticalFailed,
    ) {}

    public static function of(EvalRun $run): self
    {
        $byCase = [];

        foreach ($run->results()->with('case:id,title,is_critical')->orderBy('id')->get() as $result) {
            $byCase[$result->eval_case_id]['case'] = $result->case;
            $byCase[$result->eval_case_id][$result->variant->value] = $result->verdict;
        }

        $hasDraft = false;
        $livePassed = $draftPassed = $noAnswer = 0;
        $worse = $fixed = $criticalFailed = [];

        foreach ($byCase as $row) {
            $title = (string) $row['case']?->title;
            $live = $row[BotVariant::Live->value] ?? null;
            $draft = $row[BotVariant::Draft->value] ?? null;
            $hasDraft = $hasDraft || $draft !== null;

            // The variant that would be live after publishing: the draft when there is one.
            $checked = $draft ?? $live;

            $livePassed += $live === EvalVerdict::Pass ? 1 : 0;
            $draftPassed += $draft === EvalVerdict::Pass ? 1 : 0;
            $noAnswer += $checked === EvalVerdict::Error ? 1 : 0;

            if ($row['case']?->is_critical && $checked !== EvalVerdict::Pass) {
                $criticalFailed[] = $title;
            }

            if ($draft !== null && $live === EvalVerdict::Pass && $draft !== EvalVerdict::Pass) {
                $worse[] = $title;
            }

            if ($draft === EvalVerdict::Pass && $live !== null && $live !== EvalVerdict::Pass) {
                $fixed[] = $title;
            }
        }

        return new self($hasDraft, count($byCase), $livePassed, $draftPassed, $noAnswer, $worse, $fixed, $criticalFailed);
    }

    public function headline(): string
    {
        if (! $this->hasDraft) {
            return __('Live bot: :passed of :total good.', ['passed' => $this->livePassed, 'total' => $this->total]);
        }

        return __('Draft: :passed of :total good, :worse got worse, :fixed fixed.', ['passed' => $this->draftPassed, 'total' => $this->total, 'worse' => count($this->worse), 'fixed' => count($this->fixed)])
            .' '.__('Live bot: :passed of :total good.', ['passed' => $this->livePassed, 'total' => $this->total]);
    }

    /**
     * Why the draft must not go live. Empty when it may.
     *
     * @return list<string>
     */
    public function blockers(): array
    {
        $blockers = [];

        foreach ($this->criticalFailed as $title) {
            $blockers[] = __('A critical question is not answered well:').' '.$title;
        }

        foreach (array_diff($this->worse, $this->criticalFailed) as $title) {
            $blockers[] = __('The live bot answers this well and the draft does not:').' '.$title;
        }

        return $blockers;
    }
}
