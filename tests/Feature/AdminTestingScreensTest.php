<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BotVariant;
use App\Enums\ConversationSource;
use App\Enums\EvalRunStatus;
use App\Enums\EvalVerdict;
use App\Evals\EvalRunner;
use App\Jobs\RunEvalStep;
use App\Livewire\Panel\Bots\Teach as BotTeach;
use App\Livewire\Panel\Bots\TestChat as BotTestChat;
use App\Livewire\Panel\Checks\Index as CheckIndex;
use App\Livewire\Panel\Checks\Show as CheckShow;
use App\Livewire\Panel\Questions\Form as QuestionForm;
use App\Livewire\Panel\Questions\Index as QuestionIndex;
use App\Models\Bot;
use App\Models\Conversation;
use App\Models\EvalCase;
use App\Models\EvalRun;
use App\Models\User;
use App\Releases\ReleaseManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\Support\FakesBotProviders;
use Tests\TestCase;

/**
 * The panel screens that try a bot out: the test chat, the test questions, the checks and the publish gate.
 */
class AdminTestingScreensTest extends TestCase
{
    use FakesBotProviders;
    use RefreshDatabase;

    private Bot $bot;

    private Bot $foreignBot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bot = Bot::factory()->withPublishedPrompt('Live instructions.')->create(['name' => 'Tea support']);
        $this->foreignBot = Bot::factory()->withPublishedPrompt()->create(['name' => 'Foreign shop']);
    }

    public function test_the_new_screens_open_for_a_teacher_and_stay_inside_the_workspace(): void
    {
        $run = $this->finishedRun();
        $foreignCase = $this->question($this->foreignBot, 'Foreign question');
        $foreignRun = app(EvalRunner::class)->start($this->foreignBot);

        $this->actingAs($this->member());

        $this->get('/panel/bots/'.$this->bot->uuid.'/test')->assertOk()->assertSee('Test chat: Tea support');
        $this->get('/panel/test-questions')->assertOk()->assertSee('Delivery')->assertDontSee('Foreign question');
        $this->get('/panel/test-questions/create')->assertOk();
        $this->get('/panel/test-questions/'.EvalCase::where('bot_id', $this->bot->id)->sole()->id.'/edit')->assertOk()->assertSee('Question about Delivery?');
        $this->get('/panel/checks')->assertOk()->assertSee('Tea support')->assertDontSee('Foreign shop');
        $this->get('/panel/checks/'.$run->id)->assertOk()->assertSee('Live bot: 1 of 1 good.')->assertSee('Three days.')->assertDontSee('wire:poll');

        $this->get('/panel/bots/'.$this->foreignBot->uuid.'/test')->assertNotFound();
        $this->get('/panel/test-questions/'.$foreignCase->id.'/edit')->assertNotFound();
        $this->get('/panel/checks/'.$foreignRun->id)->assertNotFound();

        Livewire::test(QuestionIndex::class)->set('search', 'Deliv')->assertSee('Delivery');
        Livewire::test(QuestionIndex::class)->set('search', 'nothing like this')->assertDontSee('Delivery')->assertSee('No questions match.');
        Livewire::test(CheckIndex::class)->set('bot', (string) $this->foreignBot->id)->assertSee('No checks yet.')->assertDontSee('Foreign shop');
    }

    public function test_a_check_that_is_still_running_refreshes_itself(): void
    {
        Queue::fake();
        $this->question($this->bot, 'Delivery');
        $run = app(EvalRunner::class)->start($this->bot);
        $this->actingAs($this->member());

        $this->get('/panel/checks/'.$run->id)->assertOk()->assertSee('wire:poll.5s', false)->assertSee('Running: 0 of 1 answers judged.');
    }

    public function test_the_ceo_reads_checks_but_cannot_chat_or_edit_questions(): void
    {
        $run = $this->finishedRun();
        $result = $run->results()->sole();
        $this->actingAs($this->member(role: 'ceo'));

        $this->get('/panel/checks')->assertOk();
        $this->get('/panel/checks/'.$run->id)->assertOk()->assertSee('Three days.')->assertDontSee('markWrong')->assertDontSee('Back to Teach');
        $this->get('/panel/test-questions')->assertOk()->assertSee('Delivery')->assertDontSee('Add a question');
        $this->get('/panel/bots/'.$this->bot->uuid.'/test')->assertForbidden();
        $this->get('/panel/test-questions/create')->assertForbidden();
        $this->get('/panel/test-questions/'.EvalCase::first()->id.'/edit')->assertForbidden();

        Livewire::test(CheckShow::class, ['check' => $run->id])->call('markWrong', $result->id)->assertForbidden();
        Livewire::test(CheckShow::class, ['check' => $run->id])->call('markRight', $result->id)->assertForbidden();

        $this->assertNull($result->fresh()->teacher_verdict);
    }

    public function test_an_operator_sees_no_check_no_question_and_no_test_chat(): void
    {
        $run = $this->finishedRun();
        $this->actingAs($this->member(role: 'operator'));

        foreach (['checks', 'checks/'.$run->id, 'test-questions', 'test-questions/create', 'test-questions/'.EvalCase::first()->id.'/edit', 'bots/'.$this->bot->uuid.'/test'] as $path) {
            $this->get('/panel/'.$path)->assertForbidden();
        }

        Livewire::test(CheckShow::class, ['check' => $run->id])->assertForbidden();
        Livewire::test(BotTestChat::class, ['bot' => $this->bot->uuid])->assertForbidden();
    }

    public function test_the_test_chat_answers_with_the_draft_and_shows_what_the_bot_did(): void
    {
        $this->bot->update(['enabled_tools' => ['create_lead']]);
        app(ReleaseManager::class)->draft($this->bot)->update(['system_prompt' => 'Draft instructions.']);
        $this->actingAs($this->member());
        $this->fakeProviders([
            $this->claudeToolUse('create_lead', ['name' => 'Aziz', 'phone' => '+998901234567']),
            $this->claudeText('Your request is saved.'),
            $this->claudeText('Live answer.'),
        ]);

        $page = Livewire::test(BotTestChat::class, ['bot' => $this->bot->uuid])
            ->assertSee('Write the first message as a customer would.')
            ->set('message', 'Call me back')
            ->call('send')
            ->assertSet('message', '')
            ->assertSee('Call me back')
            ->assertSee('Your request is saved.')
            ->assertSee('The bot used: create_lead')
            ->assertSee('+998901234567')
            ->assertSee('test mode, not really done');

        $this->assertStringContainsString('Draft instructions.', json_encode($this->claudeRequests()[0]['system']));
        $this->assertSame(1, Conversation::where('source', ConversationSource::Test)->count());
        $this->assertSame([], $this->telegramTexts());

        // Switching to the live bot starts a new conversation.
        $page->set('variant', BotVariant::Live->value)
            ->assertDontSee('Your request is saved.')
            ->set('message', 'Hello')
            ->call('send')
            ->assertSee('Live answer.');

        $this->assertStringContainsString('Live instructions.', json_encode($this->claudeRequests()[2]['system']));
        $this->assertSame(2, Conversation::where('source', ConversationSource::Test)->count());

        $page->call('restart')->assertDontSee('Live answer.')->set('variant', 'nonsense')->assertSet('variant', BotVariant::Draft->value);
        $this->assertSame([], $this->telegramTexts(), 'Nothing of a test chat reaches Telegram.');
    }

    public function test_an_empty_or_too_long_message_asks_nothing(): void
    {
        $this->actingAs($this->member());
        $this->fakeProviders();

        Livewire::test(BotTestChat::class, ['bot' => $this->bot->uuid])->set('message', '   ')->call('send');
        Livewire::test(BotTestChat::class, ['bot' => $this->bot->uuid])->set('message', str_repeat('a', 4001))->call('send')->assertHasErrors(['message']);

        Http::assertNothingSent();
        $this->assertSame(0, Conversation::count());
    }

    public function test_the_test_chat_says_when_the_bot_did_not_answer(): void
    {
        $this->actingAs($this->member());
        $this->fakeProviders([Http::response($this->claudeError('invalid_request_error', 'Bad request'), 400)]);

        Livewire::test(BotTestChat::class, ['bot' => $this->bot->uuid])
            ->set('message', 'Hello')
            ->call('send')
            ->assertSee('The bot did not answer.')
            ->assertSee('Hello');

        $this->assertSame([], $this->telegramTexts());
    }

    public function test_a_test_question_is_saved_in_the_workspace_of_its_bot(): void
    {
        $teacher = $this->member();
        $this->actingAs($teacher);

        Livewire::test(QuestionForm::class)
            ->assertSet('isActive', true)
            ->set('bot', (string) $this->bot->id)
            ->set('title', 'Delivery to Samarkand')
            ->set('question', 'Samarqandga yetkazib berish bormi?')
            ->set('criteria', 'Says delivery exists and takes two days.')
            ->set('expectedTools', ['search_knowledge', 'no_such_tool'])
            ->set('isCritical', true)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect('/panel/test-questions');

        $case = EvalCase::sole();
        $this->assertSame([$this->bot->workspace_id, $this->bot->id, $teacher->id], [$case->workspace_id, $case->bot_id, $case->created_by]);
        $this->assertSame(['search_knowledge'], $case->expectedToolNames());
        $this->assertNull($case->expected);
        $this->assertTrue($case->is_critical);
        $this->assertTrue($case->is_active);

        Livewire::test(QuestionForm::class)
            ->set('bot', (string) $this->foreignBot->id)
            ->set('title', 'x')
            ->set('question', 'x')
            ->set('criteria', 'x')
            ->call('save')
            ->assertHasErrors(['bot']);

        Livewire::test(QuestionForm::class)->set('bot', (string) $this->bot->id)->call('save')->assertHasErrors(['title', 'question', 'criteria']);

        $this->assertSame(1, EvalCase::count(), 'A question for a bot of another workspace is refused.');

        Livewire::test(QuestionForm::class, ['record' => $case->id])
            ->assertSet('expectedTools', ['search_knowledge'])
            ->set('isActive', false)
            ->set('expectedTools', [])
            ->set('bot', (string) $this->foreignBot->id)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect('/panel/test-questions');

        $this->assertFalse($case->fresh()->is_active);
        $this->assertSame([], $case->fresh()->expectedToolNames());
        $this->assertSame($this->bot->id, $case->fresh()->bot_id, 'The bot of a question never moves.');
        $this->assertSame($this->bot->workspace_id, $case->fresh()->workspace_id);
    }

    public function test_run_the_check_saves_the_draft_and_queues_the_run(): void
    {
        Queue::fake();
        $this->question($this->bot, 'Delivery');
        $teacher = $this->member();
        $this->actingAs($teacher);

        Livewire::test(BotTeach::class, ['bot' => $this->bot->uuid])
            ->set('systemPrompt', 'Draft from the screen.')
            ->call('runCheck')
            ->assertRedirect('/panel/checks/'.EvalRun::sole()->id);

        $run = EvalRun::sole();
        $this->assertSame([$this->bot->id, $teacher->id, 2, EvalRunStatus::Pending], [$run->bot_id, $run->started_by, $run->total, $run->status]);
        $this->assertSame('Draft from the screen.', $this->bot->draftPrompt()->system_prompt);
        Queue::assertPushed(fn (RunEvalStep $job): bool => $job->runId === $run->id);
    }

    public function test_run_the_check_without_questions_only_explains(): void
    {
        Queue::fake();
        $this->actingAs($this->member());

        Livewire::test(BotTeach::class, ['bot' => $this->bot->uuid])
            ->call('runCheck')
            ->assertSee('This bot has no test questions yet.')
            ->assertNoRedirect();

        $this->assertSame(0, EvalRun::count());
        Queue::assertNothingPushed();
    }

    public function test_make_live_is_blocked_by_the_test_questions_until_a_reason_is_written(): void
    {
        $this->question($this->bot, 'Delivery');
        app(ReleaseManager::class)->draft($this->bot)->update(['system_prompt' => 'Draft instructions.']);
        $this->actingAs($this->member());

        Livewire::test(BotTeach::class, ['bot' => $this->bot->uuid])
            ->assertSee('The test questions have not been run on these changes.')
            ->assertSee('Your reason is saved with the release.')
            ->set('note', 'Try')
            ->call('publish')
            ->assertHasErrors(['overrideReason']);

        Livewire::test(BotTeach::class, ['bot' => $this->bot->uuid])
            ->set('overrideReason', 'Urgent')
            ->call('publish')
            ->assertHasErrors(['overrideReason']);

        $this->assertSame('Live instructions.', $this->bot->fresh()->publishedPrompt()->system_prompt);
        $this->assertSame(0, $this->bot->releases()->count());

        Livewire::test(BotTeach::class, ['bot' => $this->bot->uuid])
            ->set('note', 'Try')
            ->set('overrideReason', 'Urgent fix of a wrong phone number.')
            ->call('publish')
            ->assertHasNoErrors()
            ->assertSee('published against the test questions:');

        $this->assertSame('Draft instructions.', $this->bot->fresh()->publishedPrompt()->system_prompt);
        $this->assertSame('Urgent fix of a wrong phone number.', $this->bot->releases()->latest('id')->first()->gate_override);
    }

    public function test_make_live_needs_no_reason_after_a_clean_check(): void
    {
        $this->question($this->bot, 'Delivery');
        app(ReleaseManager::class)->draft($this->bot)->update(['system_prompt' => 'Draft instructions.']);
        $this->fakeProviders([
            $this->claudeText('Three days.'), $this->verdict(true),
            $this->claudeText('Three days, free.'), $this->verdict(true),
        ]);
        $run = app(EvalRunner::class)->start($this->bot);
        app(EvalRunner::class)->step($run);
        $this->actingAs($this->member());

        Livewire::test(BotTeach::class, ['bot' => $this->bot->uuid])
            ->assertSee("Check #{$run->id} passed")
            ->assertDontSee('Your reason is saved with the release.')
            ->set('note', 'Checked')
            // A reason left in the field is not recorded when nothing blocks.
            ->set('overrideReason', 'Left over from an earlier try.')
            ->call('publish')
            ->assertHasNoErrors();

        $release = $this->bot->releases()->latest('id')->first();
        $this->assertSame([$run->id, null], [$release->eval_run_id, $release->gate_override]);
    }

    public function test_an_edit_on_the_screen_after_a_clean_check_blocks_make_live_again(): void
    {
        $this->question($this->bot, 'Delivery');
        app(ReleaseManager::class)->draft($this->bot)->update(['system_prompt' => 'Draft instructions.']);
        $this->fakeProviders([
            $this->claudeText('Three days.'), $this->verdict(true),
            $this->claudeText('Three days, free.'), $this->verdict(true),
        ]);
        app(EvalRunner::class)->step(app(EvalRunner::class)->start($this->bot));
        $this->actingAs($this->member());

        // The text on the screen is what would go live, and no check has seen it.
        Livewire::test(BotTeach::class, ['bot' => $this->bot->uuid])
            ->set('systemPrompt', 'Edited after the check.')
            ->call('publish')
            ->assertHasErrors(['overrideReason']);

        $this->assertSame('Live instructions.', $this->bot->fresh()->publishedPrompt()->system_prompt);
    }

    public function test_a_teacher_marks_a_verdict_as_wrong_without_changing_the_check(): void
    {
        $run = $this->finishedRun();
        $result = $run->results()->sole();
        $this->question($this->foreignBot, 'Foreign question');
        $foreignRun = app(EvalRunner::class)->start($this->foreignBot);
        $foreignResult = $foreignRun->results()->first();
        $this->actingAs($this->member());

        Livewire::test(CheckShow::class, ['check' => $run->id])
            ->assertSee('Three days.')
            ->assertSee('not looked at')
            ->call('markWrong', $result->id)
            ->assertSee('Verdict is wrong');

        $this->assertSame(EvalVerdict::Fail, $result->fresh()->teacher_verdict);
        $this->assertSame(EvalVerdict::Pass, $result->fresh()->verdict);

        Livewire::test(CheckShow::class, ['check' => $run->id])->call('markRight', $result->id);

        $this->assertSame(EvalVerdict::Pass, $result->fresh()->teacher_verdict);
        $this->get('/panel/checks/'.$run->id)->assertOk()->assertSee('Not enough verdicts looked at yet: 1 of 20.');

        // An answer of another check, or one that has no verdict yet, cannot be marked.
        Livewire::test(CheckShow::class, ['check' => $run->id])->call('markWrong', $foreignResult->id)->assertNotFound();
        $this->assertNull($foreignResult->fresh()->teacher_verdict);

        $result->update(['verdict' => EvalVerdict::Error, 'teacher_verdict' => null]);
        Livewire::test(CheckShow::class, ['check' => $run->id])->call('markRight', $result->id)->assertForbidden();

        Livewire::test(CheckShow::class, ['check' => $run->id])->set('verdict', 'pass')->assertSee('No answers match.');
        Livewire::test(CheckShow::class, ['check' => $run->id])->set('variant', 'live')->assertSee('Three days.');
    }

    private function finishedRun(): EvalRun
    {
        $this->question($this->bot, 'Delivery');
        $this->fakeProviders([$this->claudeText('Three days.'), $this->verdict(true)]);

        $run = app(EvalRunner::class)->start($this->bot);
        app(EvalRunner::class)->step($run);

        return $run->fresh();
    }

    private function question(Bot $bot, string $title): EvalCase
    {
        return EvalCase::create([
            'workspace_id' => $bot->workspace_id,
            'bot_id' => $bot->id,
            'title' => $title,
            'question' => "Question about {$title}?",
            'criteria' => 'Answers the question.',
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function verdict(bool $passed): array
    {
        return $this->claudeToolUse('record_verdict', ['passed' => $passed, 'reason' => 'Checked.']);
    }

    private function member(string $role = 'admin'): User
    {
        $user = User::factory()->create();
        $user->workspaces()->attach($this->bot->workspace_id, ['role' => $role]);

        return $user;
    }
}
