<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Evals\EvalRunner;
use App\Models\EvalRun;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * One step of a check of the test questions. It answers as many questions as
 * fit in its time and queues itself again until the run is over.
 *
 * Steps go to their own queue, which the scheduler serves after the queue of
 * customer messages.
 */
class RunEvalStep implements ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly int $runId)
    {
        $this->onQueue((string) config('bots.eval.queue'));
    }

    public function handle(EvalRunner $runner): void
    {
        $run = EvalRun::with('bot')->find($this->runId);

        if ($run === null || $run->status->isOver()) {
            return;
        }

        $lock = Cache::lock('eval:'.$run->id, (int) config('bots.eval.stalled_after'));

        if (! $lock->get()) {
            return;
        }

        try {
            $over = $runner->step($run);
        } catch (Throwable $exception) {
            // The scheduler queues a stalled run again; it gives up after bots.eval.give_up_after.
            report($exception);

            return;
        } finally {
            $lock->release();
        }

        if (! $over) {
            self::dispatch($run->id);
        }
    }
}
