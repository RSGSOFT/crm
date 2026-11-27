<?php

declare(strict_types=1);

namespace App\Evals;

use App\Enums\EvalRunStatus;
use App\Models\Bot;

/**
 * Decides whether a bot's draft may go live.
 *
 * A bot with test questions may be published only on a finished check of
 * exactly this draft, in which no critical question fails and no question
 * the live bot answers well got worse. A bot without test questions is not held back.
 */
final class PublishGate
{
    public function __construct(private readonly DraftFingerprint $fingerprint) {}

    public function check(Bot $bot): GateDecision
    {
        if (! $bot->evalCases()->where('is_active', true)->exists()) {
            return new GateDecision(true);
        }

        $run = $bot->evalRuns()->where('fingerprint', $this->fingerprint->for($bot))->orderByDesc('id')->first();

        if ($run === null) {
            return new GateDecision(false, [__('The test questions have not been run on these changes. Run the check first.')]);
        }

        if ($run->status === EvalRunStatus::Failed) {
            return new GateDecision(false, [__('The last check stopped before the end. Run it again.')], $run);
        }

        if ($run->status !== EvalRunStatus::Finished) {
            return new GateDecision(false, [__('The check is still running (:done of :total). Wait until it ends.', ['done' => $run->done, 'total' => $run->total])], $run);
        }

        $blockers = RunSummary::of($run)->blockers();

        return new GateDecision($blockers === [], $blockers, $run);
    }
}
