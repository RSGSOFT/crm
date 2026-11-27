<?php

declare(strict_types=1);

namespace App\Evals;

use App\Agent\AgentBudget;
use App\Enums\BotVariant;
use App\Enums\ConversationSource;
use App\Enums\EvalRunStatus;
use App\Enums\EvalVerdict;
use App\Evals\Exceptions\NoEvalCases;
use App\Jobs\RunEvalStep;
use App\Models\Bot;
use App\Models\EvalResult;
use App\Models\EvalRun;
use App\Models\User;
use App\Releases\ReleaseManager;
use App\Sandbox\SandboxChat;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Runs the test questions of a bot: every question is answered by the live
 * bot and, when there are unpublished changes, by the draft; the checker
 * model judges each answer.
 *
 * A run is worked through in short steps, because the hosting has no
 * permanent worker: each step answers as many questions as fit in its time.
 */
final class EvalRunner
{
    public function __construct(
        private readonly SandboxChat $chat,
        private readonly Judge $judge,
        private readonly ReleaseManager $releases,
        private readonly DraftFingerprint $fingerprint,
    ) {}

    /**
     * Creates a run with one waiting result per question and variant. Nothing is sent to the model yet.
     *
     * @throws NoEvalCases
     */
    public function start(Bot $bot, ?User $by = null): EvalRun
    {
        $cases = $bot->evalCases()->where('is_active', true)->orderBy('id')->get();

        if ($cases->isEmpty()) {
            throw new NoEvalCases('This bot has no test questions yet.');
        }

        $variants = [];

        if ($bot->published_prompt_version_id !== null) {
            $variants[] = BotVariant::Live;
        }

        if ($variants === [] || ! $this->releases->changes($bot)->isEmpty()) {
            $variants[] = BotVariant::Draft;
        }

        return DB::transaction(function () use ($bot, $by, $cases, $variants): EvalRun {
            $run = EvalRun::create([
                'workspace_id' => $bot->workspace_id,
                'bot_id' => $bot->id,
                'status' => EvalRunStatus::Pending,
                'fingerprint' => $this->fingerprint->for($bot),
                'bot_model' => $bot->resolvedModel(),
                'judge_model' => (string) config('bots.eval.judge_model'),
                'release_id' => $bot->current_release_id,
                'draft_prompt_version_id' => $bot->draftPrompt()?->id,
                'total' => $cases->count() * count($variants),
                'started_by' => $by?->id,
            ]);

            foreach ($cases as $case) {
                foreach ($variants as $variant) {
                    EvalResult::create([
                        'workspace_id' => $bot->workspace_id,
                        'bot_id' => $bot->id,
                        'eval_run_id' => $run->id,
                        'eval_case_id' => $case->id,
                        'variant' => $variant,
                        'verdict' => EvalVerdict::Pending,
                    ]);
                }
            }

            return $run;
        });
    }

    /**
     * Works on a run for about the given number of seconds.
     *
     * @return bool true when the run is over
     */
    public function step(EvalRun $run, ?float $seconds = null): bool
    {
        if ($run->status->isOver()) {
            return true;
        }

        $deadline = microtime(true) + ($seconds ?? (float) config('bots.eval.step_seconds'));
        $run->update(['status' => EvalRunStatus::Running]);

        do {
            $result = $run->results()->with('case')->where('verdict', EvalVerdict::Pending)->orderBy('id')->first();

            if ($result === null) {
                $run->update(['status' => EvalRunStatus::Finished, 'finished_at' => now()]);

                return true;
            }

            $this->evaluate($run, $result);
        } while (microtime(true) < $deadline);

        return false;
    }

    /**
     * Picks up runs whose step was lost and stops runs that make no progress. Called from the scheduler.
     *
     * @return int runs queued again
     */
    public function recoverStalled(): int
    {
        $open = [EvalRunStatus::Pending, EvalRunStatus::Running];

        EvalRun::whereIn('status', $open)
            ->where('updated_at', '<', now()->subSeconds((int) config('bots.eval.give_up_after')))
            ->update(['status' => EvalRunStatus::Failed, 'error' => 'The check made no progress and was stopped.', 'finished_at' => now()]);

        $stalled = EvalRun::whereIn('status', $open)
            ->where('updated_at', '<', now()->subSeconds((int) config('bots.eval.stalled_after')))
            ->pluck('id');

        foreach ($stalled as $id) {
            RunEvalStep::dispatch((int) $id);
        }

        return $stalled->count();
    }

    private function evaluate(EvalRun $run, EvalResult $result): void
    {
        $case = $result->case;
        $tokensIn = $tokensOut = 0;

        try {
            $conversation = $this->chat->open($run->bot, ConversationSource::Eval, $run->id.':'.$case->id.':'.$result->variant->value);
            $reply = $this->chat->ask(
                $conversation,
                (string) $case->question,
                $result->variant,
                AgentBudget::start((float) config('bots.eval.answer_budget')),
            );

            $tokensIn += (int) $reply->usage?->inputTokens;
            $tokensOut += (int) $reply->usage?->outputTokens;
            $missing = array_values(array_diff($case->expectedToolNames(), $reply->toolNames()));

            if ($reply->failed()) {
                [$verdict, $reason] = [EvalVerdict::Error, 'The bot did not answer: '.$reply->error];
            } elseif ($missing !== []) {
                [$verdict, $reason] = [EvalVerdict::Fail, 'The bot did not use: '.implode(', ', $missing).'.'];
            } else {
                $judged = $this->judge->assess($case, $reply->text, $reply->toolNames());
                $tokensIn += $judged->usage->inputTokens;
                $tokensOut += $judged->usage->outputTokens;
                [$verdict, $reason] = [$judged->passed ? EvalVerdict::Pass : EvalVerdict::Fail, $judged->reason];
            }

            $result->update([
                'verdict' => $verdict,
                'reason' => $reason,
                'answer' => $reply->text === '' ? null : $reply->text,
                'tools' => $reply->toolNames(),
                'conversation_id' => $conversation->id,
                'latency_ms' => $reply->latencyMs,
            ]);
        } catch (Throwable $exception) {
            report($exception);

            $result->update([
                'verdict' => EvalVerdict::Error,
                'reason' => 'The checker did not answer: '.$exception->getMessage(),
                'answer' => isset($reply) && $reply->text !== '' ? $reply->text : null,
                'conversation_id' => isset($conversation) ? $conversation->id : null,
            ]);
        }

        $run->update([
            'done' => $run->done + 1,
            'tokens_in' => $run->tokens_in + $tokensIn,
            'tokens_out' => $run->tokens_out + $tokensOut,
        ]);
    }
}
