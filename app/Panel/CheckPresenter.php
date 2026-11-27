<?php

declare(strict_types=1);

namespace App\Panel;

use App\Enums\EvalRunStatus;
use App\Evals\DraftFingerprint;
use App\Evals\RunSummary;
use App\Models\EvalResult;
use App\Models\EvalRun;

/**
 * A check of the test questions in the words the panel shows.
 */
final class CheckPresenter
{
    public static function headline(EvalRun $run): string
    {
        return match ($run->status) {
            EvalRunStatus::Finished => RunSummary::of($run)->headline(),
            EvalRunStatus::Failed => __('Stopped before the end: :error', ['error' => $run->error]),
            default => __('Running: :done of :total answers judged. This page shows the result when it ends; reload it in a minute.', ['done' => $run->done, 'total' => $run->total]),
        };
    }

    /**
     * @return list<string>
     */
    public static function blockers(EvalRun $run): array
    {
        return $run->status === EvalRunStatus::Finished ? RunSummary::of($run)->blockers() : [];
    }

    /**
     * @return list<string>
     */
    public static function fixed(EvalRun $run): array
    {
        return RunSummary::of($run)->fixed;
    }

    /**
     * Whether the bot, its knowledge and the questions are still what this check judged.
     */
    public static function isCurrent(EvalRun $run): bool
    {
        return $run->bot !== null && app(DraftFingerprint::class)->for($run->bot) === $run->fingerprint;
    }

    public static function isStale(EvalRun $run): bool
    {
        return $run->status === EvalRunStatus::Finished && ! self::isCurrent($run);
    }

    /**
     * The colour of the status label (docs/DESIGN.md, rule 6).
     */
    public static function statusColor(EvalRunStatus $status): string
    {
        return match ($status) {
            EvalRunStatus::Finished => 'success',
            EvalRunStatus::Failed => 'danger',
            default => 'warning',
        };
    }

    /**
     * Share of the latest verdicts a teacher looked at in which the checker model was right.
     */
    public static function agreement(EvalRun $run): string
    {
        $sample = (int) config('bots.eval.agreement_sample');
        $marked = EvalResult::where('bot_id', $run->bot_id)->whereNotNull('teacher_verdict')->orderByDesc('updated_at')->limit($sample)->get();

        if ($marked->count() < $sample) {
            return __('Not enough verdicts looked at yet: :count of :sample. Mark verdicts in the table below as right or wrong.', ['count' => $marked->count(), 'sample' => $sample]);
        }

        $agreed = $marked->filter(fn (EvalResult $result): bool => $result->teacher_verdict === $result->verdict)->count();
        $percent = (int) round($agreed * 100 / $marked->count());
        $enough = $percent >= (int) config('bots.eval.agreement_min');

        return __(':percent% of the last :count looked-at verdicts.', ['percent' => $percent, 'count' => $marked->count()])
            .($enough ? '' : ' '.__('This is too low: set a stronger checker model (BOTS_JUDGE_MODEL).'));
    }
}
