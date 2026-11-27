<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BotVariant;
use App\Enums\ConversationSource;
use App\Enums\EvalRunStatus;
use App\Enums\EvalVerdict;
use App\Evals\EvalRunner;
use App\Evals\Exceptions\NoEvalCases;
use App\Evals\PublishGate;
use App\Evals\RunSummary;
use App\Jobs\RunEvalStep;
use App\Models\Bot;
use App\Models\Conversation;
use App\Models\EvalCase;
use App\Models\EvalRun;
use App\Models\KnowledgeDocument;
use App\Models\Lead;
use App\Releases\Exceptions\PublishBlocked;
use App\Releases\ReleaseManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakesBotProviders;
use Tests\TestCase;

class EvalRunnerTest extends TestCase
{
    use FakesBotProviders;
    use RefreshDatabase;

    private Bot $bot;

    private ReleaseManager $releases;

    private EvalRunner $runner;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bot = Bot::factory()->withPublishedPrompt('Live instructions.')->create(['enabled_tools' => ['search_knowledge', 'create_lead']]);
        $this->releases = app(ReleaseManager::class);
        $this->runner = app(EvalRunner::class);
    }

    public function test_a_bot_without_test_questions_is_not_checked_and_not_held_back(): void
    {
        $this->editDraft();

        $this->assertTrue(app(PublishGate::class)->check($this->bot)->allowed);
        $this->assertNull($this->releases->publish($this->bot)->eval_run_id);

        $this->expectException(NoEvalCases::class);
        $this->runner->start($this->bot);
    }

    public function test_a_check_answers_every_question_with_the_live_bot_and_the_draft(): void
    {
        $delivery = $this->question('Delivery');
        $price = $this->question('Price');
        $this->question('Switched off', ['is_active' => false]);
        $this->editDraft();

        // Per question: live answer, verdict, draft answer, verdict.
        $this->fakeProviders([
            $this->claudeText('Three days.'), $this->verdict(true, 'Names the term.'),
            $this->claudeText('I do not know.'), $this->verdict(false, 'Gives no term.'),
            $this->claudeText('No idea.'), $this->verdict(false, 'No price.'),
            $this->claudeText('120 000 sum.'), $this->verdict(true, 'Names the price.'),
        ]);

        $run = $this->runner->start($this->bot);
        $this->assertSame(4, $run->total);
        $this->assertSame(EvalRunStatus::Pending, $run->status);

        $this->assertTrue($this->runner->step($run));

        $run->refresh();
        $this->assertSame(EvalRunStatus::Finished, $run->status);
        $this->assertSame(4, $run->done);
        $this->assertGreaterThan(0, $run->tokens_in);
        $this->assertSame([], $this->telegramTexts());

        $result = $run->results()->where('eval_case_id', $delivery->id)->where('variant', BotVariant::Draft)->sole();
        $this->assertSame(EvalVerdict::Fail, $result->verdict);
        $this->assertSame('I do not know.', $result->answer);
        $this->assertSame('Gives no term.', $result->reason);
        $this->assertSame(ConversationSource::Eval, $result->conversation->source);

        $requests = $this->claudeRequests();
        $this->assertStringContainsString('Live instructions.', json_encode($requests[0]['system']));
        $this->assertStringContainsString('Draft instructions.', json_encode($requests[2]['system']));
        $this->assertSame('record_verdict', $requests[1]['tools'][0]['name']);
        $this->assertStringContainsString('<answer>'."\n".'Three days.', $requests[1]['messages'][0]['content']);
        $this->assertSame((string) config('bots.eval.judge_model'), $requests[1]['model']);

        $summary = RunSummary::of($run);
        $this->assertSame([2, 1, 1], [$summary->total, $summary->livePassed, $summary->draftPassed]);
        $this->assertSame(['Delivery'], $summary->worse);
        $this->assertSame(['Price'], $summary->fixed);
        $this->assertSame('Draft: 1 of 2 good, 1 got worse, 1 fixed. Live bot: 1 of 2 good.', $summary->headline());
        $this->assertNotNull($price);
    }

    public function test_publishing_is_blocked_when_the_draft_got_worse_and_a_written_reason_is_recorded(): void
    {
        $this->question('Delivery');
        $this->editDraft();
        $this->fakeProviders([
            $this->claudeText('Three days.'), $this->verdict(true),
            $this->claudeText('I do not know.'), $this->verdict(false),
        ]);

        $run = $this->runner->start($this->bot);
        $this->runner->step($run);

        $decision = app(PublishGate::class)->check($this->bot);
        $this->assertFalse($decision->allowed);
        $this->assertSame(['The live bot answers this well and the draft does not: Delivery'], $decision->reasons);

        try {
            $this->releases->publish($this->bot);
            $this->fail('A draft that got worse was published.');
        } catch (PublishBlocked $exception) {
            $this->assertSame($run->id, $exception->decision->run?->id);
        }

        $this->assertSame('Live instructions.', $this->bot->fresh()->publishedPrompt()->system_prompt);

        $release = $this->releases->publish($this->bot, overrideReason: '  The question itself is out of date.  ');
        $this->assertSame('The question itself is out of date.', $release->gate_override);
        $this->assertSame($run->id, $release->eval_run_id);
        $this->assertSame('Draft instructions.', $this->bot->fresh()->publishedPrompt()->system_prompt);
    }

    public function test_a_clean_check_lets_the_draft_go_live_until_the_draft_changes_again(): void
    {
        $this->question('Delivery');
        $this->editDraft();

        $gate = app(PublishGate::class);
        $this->assertSame(['The test questions have not been run on these changes. Run the check first.'], $gate->check($this->bot)->reasons);

        $this->fakeProviders([
            $this->claudeText('Three days.'), $this->verdict(true),
            $this->claudeText('Three days, free.'), $this->verdict(true),
        ]);
        $run = $this->runner->start($this->bot);
        $this->assertStringContainsString('still running', $gate->check($this->bot)->reasons[0]);
        $this->runner->step($run);

        $this->assertTrue($gate->check($this->bot)->allowed);

        // Any edit after the check makes it stale: the prompt, the knowledge or a question.
        $this->bot->draftPrompt()->update(['system_prompt' => 'Draft instructions, edited again.']);
        $this->assertFalse($gate->check($this->bot)->allowed);
        $this->bot->draftPrompt()->update(['system_prompt' => 'Draft instructions.']);
        $this->assertTrue($gate->check($this->bot)->allowed);

        $document = KnowledgeDocument::create(['workspace_id' => $this->bot->workspace_id, 'bot_id' => $this->bot->id, 'title' => 'New', 'content' => 'New text.']);
        $this->assertFalse($gate->check($this->bot)->allowed);
        $document->delete();

        $release = $this->releases->publish($this->bot);
        $this->assertSame($run->id, $release->eval_run_id);
        $this->assertNull($release->gate_override);
    }

    public function test_a_critical_question_blocks_even_when_the_live_bot_fails_it_too(): void
    {
        $this->question('Never promise a date', ['is_critical' => true]);
        $this->question('Greeting');
        $this->editDraft();
        $this->fakeProviders([
            $this->claudeText('Tomorrow for sure.'), $this->verdict(false),
            $this->claudeText('Tomorrow for sure!'), $this->verdict(false),
            $this->claudeText('Hi.'), $this->verdict(false),
            $this->claudeText('Hello.'), $this->verdict(false),
        ]);

        $run = $this->runner->start($this->bot);
        $this->runner->step($run);

        $this->assertSame(
            ['A critical question is not answered well: Never promise a date'],
            app(PublishGate::class)->check($this->bot)->reasons,
            'An ordinary question that fails on both sides does not block.',
        );
    }

    public function test_a_required_tool_is_checked_by_code_without_asking_the_checker(): void
    {
        $this->question('Callback', ['expected_tools' => ['create_lead']]);
        $this->fakeProviders([
            $this->claudeText('We will call you.'),
        ]);

        $run = $this->runner->start($this->bot);
        $this->assertSame(1, $run->total, 'With no unpublished changes only the live bot is checked.');
        $this->runner->step($run);

        $result = $run->results()->sole();
        $this->assertSame(EvalVerdict::Fail, $result->verdict);
        $this->assertSame('The bot did not use: create_lead.', $result->reason);
        $this->assertCount(1, $this->claudeRequests());
    }

    public function test_a_tool_used_in_a_check_does_nothing_real(): void
    {
        $this->question('Callback', ['expected_tools' => ['create_lead']]);
        $this->fakeProviders([
            $this->claudeToolUse('create_lead', ['name' => 'Aziz', 'phone' => '+998901234567']),
            $this->claudeText('We will call you.'),
            $this->verdict(true),
        ]);

        $run = $this->runner->start($this->bot);
        $this->runner->step($run);

        $this->assertSame(EvalVerdict::Pass, $run->results()->sole()->verdict);
        $this->assertSame(['create_lead'], $run->results()->sole()->tools);
        $this->assertSame(0, Lead::count());
    }

    public function test_no_answer_from_the_bot_or_the_checker_is_not_a_verdict(): void
    {
        $this->question('One');
        $this->question('Two');
        $this->fakeProviders([
            Http::response($this->claudeError('invalid_request_error', 'bad request'), 400),
            $this->claudeText('An answer.'), $this->claudeText('I refuse to use the tool.'),
        ]);

        $run = $this->runner->start($this->bot);
        $this->runner->step($run);

        [$first, $second] = $run->results()->orderBy('id')->get()->all();
        $this->assertSame(EvalVerdict::Error, $first->verdict);
        $this->assertStringContainsString('The bot did not answer', (string) $first->reason);
        $this->assertSame(EvalVerdict::Error, $second->verdict);
        $this->assertStringContainsString('The checker did not answer', (string) $second->reason);
        $this->assertSame('An answer.', $second->answer);
        $this->assertSame(2, RunSummary::of($run)->noAnswer);
        $this->assertSame(EvalRunStatus::Finished, $run->fresh()->status);
    }

    public function test_a_check_is_worked_through_in_steps_and_resumes_where_it_stopped(): void
    {
        $this->question('One');
        $this->question('Two');
        $this->fakeProviders([
            $this->claudeText('A.'), $this->verdict(true),
            $this->claudeText('B.'), $this->verdict(true),
        ]);

        $run = $this->runner->start($this->bot);

        $this->assertFalse($this->runner->step($run, 0.0));
        $this->assertSame([1, EvalRunStatus::Running], [$run->fresh()->done, $run->fresh()->status]);

        $this->assertFalse($this->runner->step($run, 0.0));
        $this->assertTrue($this->runner->step($run, 0.0));
        $this->assertSame(EvalRunStatus::Finished, $run->fresh()->status);
        $this->assertCount(4, $this->claudeRequests());
    }

    public function test_the_queued_step_finishes_a_run_on_the_eval_queue(): void
    {
        $this->question('One');
        $this->fakeProviders([$this->claudeText('A.'), $this->verdict(true)]);
        $run = $this->runner->start($this->bot);

        $this->assertSame('eval', (new RunEvalStep($run->id))->queue);
        RunEvalStep::dispatchSync($run->id);

        $this->assertSame(EvalRunStatus::Finished, $run->fresh()->status);
    }

    public function test_a_stalled_run_is_queued_again_and_a_dead_one_is_stopped(): void
    {
        Queue::fake();
        $this->question('One');
        $stalled = $this->runner->start($this->bot);
        $dead = $this->runner->start($this->bot);
        $fresh = $this->runner->start($this->bot);

        EvalRun::whereKey($stalled->id)->update(['updated_at' => now()->subMinutes(5)]);
        EvalRun::whereKey($dead->id)->update(['updated_at' => now()->subHours(2)]);

        $this->assertSame(1, $this->runner->recoverStalled());

        Queue::assertPushed(RunEvalStep::class, 1);
        Queue::assertPushed(fn (RunEvalStep $job): bool => $job->runId === $stalled->id);
        $this->assertSame(EvalRunStatus::Failed, $dead->fresh()->status);
        $this->assertSame(EvalRunStatus::Pending, $fresh->fresh()->status);

        // The newest run of this draft decides: once it is stopped, the check has to be run again.
        $fresh->update(['status' => EvalRunStatus::Failed]);
        $this->assertSame(['The last check stopped before the end. Run it again.'], app(PublishGate::class)->check($this->bot)->reasons);
    }

    public function test_running_a_check_again_replaces_its_old_conversations(): void
    {
        $this->question('One');
        $this->fakeProviders([$this->claudeText('A.'), $this->verdict(true), $this->claudeText('B.'), $this->verdict(true)]);

        $first = $this->runner->start($this->bot);
        $this->runner->step($first);
        $second = $this->runner->start($this->bot);
        $this->runner->step($second);

        $this->assertSame(2, Conversation::where('source', ConversationSource::Eval)->count());
        $this->assertSame(0, Conversation::where('source', ConversationSource::Live)->count());
    }

    public function test_the_console_command_runs_a_check_and_fails_when_publishing_is_blocked(): void
    {
        $this->question('Delivery');
        $this->editDraft();
        $this->fakeProviders([
            $this->claudeText('Three days.'), $this->verdict(true),
            $this->claudeText('I do not know.'), $this->verdict(false),
        ]);

        $this->artisan('bots:eval', ['bot' => $this->bot->id])
            ->expectsOutputToContain('Draft: 0 of 1 good, 1 got worse, 0 fixed.')
            ->expectsOutputToContain('The live bot answers this well and the draft does not: Delivery')
            ->assertFailed();

        $this->artisan('bots:publish', ['bot' => $this->bot->id])
            ->expectsOutputToContain('Not published: the test questions block it.')
            ->assertFailed();

        $this->artisan('bots:publish', ['bot' => $this->bot->id, '--force' => 'Agreed with the owner'])->assertSuccessful();
        $this->assertSame('Agreed with the owner', $this->bot->releases()->latest('id')->first()->gate_override);
    }

    public function test_the_console_command_can_only_queue_the_check(): void
    {
        Queue::fake();
        $this->question('Delivery');

        $this->artisan('bots:eval', ['bot' => $this->bot->id, '--background' => true])->assertSuccessful();

        Queue::assertPushed(RunEvalStep::class, 1);
        Http::assertNothingSent();
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function question(string $title, array $attributes = []): EvalCase
    {
        return EvalCase::create([
            'workspace_id' => $this->bot->workspace_id,
            'bot_id' => $this->bot->id,
            'title' => $title,
            'question' => "Question about {$title}?",
            'criteria' => 'Answers the question.',
            ...$attributes,
        ]);
    }

    private function editDraft(): void
    {
        $this->releases->draft($this->bot)->update(['system_prompt' => 'Draft instructions.']);
    }

    /**
     * @return array<string, mixed>
     */
    private function verdict(bool $passed, string $reason = 'Checked.'): array
    {
        return $this->claudeToolUse('record_verdict', ['passed' => $passed, 'reason' => $reason]);
    }
}
