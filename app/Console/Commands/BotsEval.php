<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\FindsBot;
use App\Enums\EvalRunStatus;
use App\Evals\EvalRunner;
use App\Evals\Exceptions\NoEvalCases;
use App\Evals\RunSummary;
use App\Jobs\RunEvalStep;
use Illuminate\Console\Command;

class BotsEval extends Command
{
    use FindsBot;

    protected $signature = 'bots:eval {bot : Bot id or uuid}
        {--background : Only queue the check; the scheduler runs it}';

    protected $description = 'Run the test questions of a bot on the live bot and on its draft (calls the Claude API, costs money)';

    public function handle(EvalRunner $runner): int
    {
        $bot = $this->findBot((string) $this->argument('bot'));

        if ($bot === null) {
            return self::FAILURE;
        }

        try {
            $run = $runner->start($bot);
        } catch (NoEvalCases $exception) {
            $this->error($exception->getMessage().' Add them in the admin panel: Test questions.');

            return self::FAILURE;
        }

        if ($this->option('background')) {
            RunEvalStep::dispatch($run->id);
            $this->info("Check #{$run->id} is queued: {$run->total} answers to judge.");

            return self::SUCCESS;
        }

        $this->line("Check #{$run->id}: {$run->total} answers, bot model {$run->bot_model}, checker {$run->judge_model}.");

        while (! $runner->step($run)) {
            $this->line("  {$run->done} of {$run->total}");
        }

        if ($run->status !== EvalRunStatus::Finished) {
            $this->error('The check stopped: '.$run->error);

            return self::FAILURE;
        }

        $summary = RunSummary::of($run);
        $this->info($summary->headline());

        if ($summary->noAnswer > 0) {
            $this->warn("No answer on {$summary->noAnswer} question(s): the bot or the checker did not respond.");
        }

        foreach ($summary->fixed as $title) {
            $this->line(' fixed: '.$title);
        }

        foreach ($summary->blockers() as $blocker) {
            $this->line(' ! '.$blocker);
        }

        $this->line("Tokens: {$run->tokens_in} in, {$run->tokens_out} out.");

        if ($summary->blockers() !== []) {
            $this->error('Publishing is blocked until these are fixed.');

            return self::FAILURE;
        }

        return self::SUCCESS;
    }
}
