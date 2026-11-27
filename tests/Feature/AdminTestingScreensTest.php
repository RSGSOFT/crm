<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\BotVariant;
use App\Enums\ConversationSource;
use App\Enums\EvalRunStatus;
use App\Enums\EvalVerdict;
use App\Evals\EvalRunner;
use App\Filament\Resources\Bots\Pages\TeachBot;
use App\Filament\Resources\Bots\Pages\TestBot;
use App\Filament\Resources\EvalCases\Pages\CreateEvalCase;
use App\Filament\Resources\EvalCases\Pages\EditEvalCase;
use App\Filament\Resources\EvalRuns\Pages\ViewEvalRun;
use App\Filament\Resources\EvalRuns\RelationManagers\ResultsRelationManager;
use App\Jobs\RunEvalStep;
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

        $this->get('/admin/bots/'.$this->bot->uuid.'/test')->assertOk()->assertSee('Test chat: Tea support');
        $this->get('/admin/test-questions')->assertOk()->assertSee('Delivery')->assertDontSee('Foreign question');
        $this->get('/admin/checks')->assertOk()->assertSee('Tea support')->assertDontSee('Foreign shop');
        $this->get('/admin/checks/'.$run->id)->assertOk()->assertSee('Live bot: 1 of 1 good.');

        $this->get('/admin/bots/'.$this->foreignBot->uuid.'/test')->assertNotFound();
        $this->get('/admin/test-questions/'.$foreignCase->id.'/edit')->assertNotFound();
        $this->get('/admin/checks/'.$foreignRun->id)->assertNotFound();
    }

    public function test_the_ceo_reads_checks_but_cannot_chat_or_edit_questions(): void
    {
        $run = $this->finishedRun();
        $this->actingAs($this->member(role: 'ceo'));

        $this->get('/admin/checks/'.$run->id)->assertOk();
        $this->get('/admin/bots/'.$this->bot->uuid.'/test')->assertForbidden();
        $this->get('/admin/test-questions/create')->assertForbidden();
        $this->get('/admin/test-questions/'.EvalCase::first()->id.'/edit')->assertForbidden();

        Livewire::test(ResultsRelationManager::class, ['ownerRecord' => $run, 'pageClass' => ViewEvalRun::class])
            ->assertTableActionHidden('wrong', $run->results()->first());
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

        $page = Livewire::test(TestBot::class, ['record' => $this->bot->getRouteKey()])
            ->set('message', 'Call me back')
            ->call('send')
            ->assertSet('message', '')
            ->assertSee('Call me back')
            ->assertSee('Your request is saved.')
            ->assertSee('The bot used: create_lead')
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
    }

    public function test_an_empty_message_asks_nothing(): void
    {
        $this->actingAs($this->member());
        $this->fakeProviders();

        Livewire::test(TestBot::class, ['record' => $this->bot->getRouteKey()])->set('message', '   ')->call('send');

        Http::assertNothingSent();
        $this->assertSame(0, Conversation::count());
    }

    public function test_a_test_question_is_saved_in_the_workspace_of_its_bot(): void
    {
        $teacher = $this->member();
        $this->actingAs($teacher);

        Livewire::test(CreateEvalCase::class)
            ->fillForm([
                'bot_id' => $this->bot->id,
                'title' => 'Delivery to Samarkand',
                'question' => 'Samarqandga yetkazib berish bormi?',
                'criteria' => 'Says delivery exists and takes two days.',
                'expected_tools' => ['search_knowledge'],
                'is_critical' => true,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $case = EvalCase::sole();
        $this->assertSame([$this->bot->workspace_id, $this->bot->id, $teacher->id], [$case->workspace_id, $case->bot_id, $case->created_by]);
        $this->assertSame(['search_knowledge'], $case->expectedToolNames());
        $this->assertTrue($case->is_critical);
        $this->assertTrue($case->is_active);

        Livewire::test(CreateEvalCase::class)
            ->fillForm(['bot_id' => $this->foreignBot->id, 'title' => 'x', 'question' => 'x', 'criteria' => 'x'])
            ->call('create');

        $this->assertSame(1, EvalCase::count(), 'A question for a bot of another workspace is refused.');

        Livewire::test(EditEvalCase::class, ['record' => $case->getRouteKey()])
            ->fillForm(['is_active' => false, 'expected_tools' => []])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertFalse($case->fresh()->is_active);
        $this->assertSame([], $case->fresh()->expectedToolNames());
        $this->assertSame($this->bot->id, $case->fresh()->bot_id);
    }

    public function test_run_the_check_saves_the_draft_and_queues_the_run(): void
    {
        Queue::fake();
        $this->question($this->bot, 'Delivery');
        $teacher = $this->member();
        $this->actingAs($teacher);

        Livewire::test(TeachBot::class, ['record' => $this->bot->getRouteKey()])
            ->fillForm(['system_prompt' => 'Draft from the screen.'])
            ->callAction('check');

        $run = EvalRun::sole();
        $this->assertSame([$this->bot->id, $teacher->id, 2, EvalRunStatus::Pending], [$run->bot_id, $run->started_by, $run->total, $run->status]);
        $this->assertSame('Draft from the screen.', $this->bot->draftPrompt()->system_prompt);
        Queue::assertPushed(fn (RunEvalStep $job): bool => $job->runId === $run->id);
    }

    public function test_run_the_check_without_questions_only_explains(): void
    {
        Queue::fake();
        $this->actingAs($this->member());

        Livewire::test(TeachBot::class, ['record' => $this->bot->getRouteKey()])->callAction('check');

        $this->assertSame(0, EvalRun::count());
        Queue::assertNothingPushed();
    }

    public function test_make_live_is_blocked_by_the_test_questions_until_a_reason_is_written(): void
    {
        $this->question($this->bot, 'Delivery');
        app(ReleaseManager::class)->draft($this->bot)->update(['system_prompt' => 'Draft instructions.']);
        $this->actingAs($this->member());

        Livewire::test(TeachBot::class, ['record' => $this->bot->getRouteKey()])
            ->assertSee('The test questions have not been run on these changes.')
            ->callAction('publish', ['note' => 'Try'])
            ->assertHasActionErrors(['override_reason']);

        $this->assertSame('Live instructions.', $this->bot->fresh()->publishedPrompt()->system_prompt);

        Livewire::test(TeachBot::class, ['record' => $this->bot->getRouteKey()])
            ->callAction('publish', ['note' => 'Try', 'override_reason' => 'Urgent fix of a wrong phone number.'])
            ->assertHasNoActionErrors();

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

        Livewire::test(TeachBot::class, ['record' => $this->bot->getRouteKey()])
            ->assertSee("Check #{$run->id} passed")
            ->callAction('publish', ['note' => 'Checked'])
            ->assertHasNoActionErrors();

        $release = $this->bot->releases()->latest('id')->first();
        $this->assertSame([$run->id, null], [$release->eval_run_id, $release->gate_override]);
    }

    public function test_a_teacher_marks_a_verdict_as_wrong_without_changing_the_check(): void
    {
        $run = $this->finishedRun();
        $result = $run->results()->sole();
        $this->actingAs($this->member());

        Livewire::test(ResultsRelationManager::class, ['ownerRecord' => $run, 'pageClass' => ViewEvalRun::class])
            ->assertCanSeeTableRecords([$result])
            ->callTableAction('wrong', $result);

        $this->assertSame(EvalVerdict::Fail, $result->fresh()->teacher_verdict);
        $this->assertSame(EvalVerdict::Pass, $result->fresh()->verdict);

        Livewire::test(ResultsRelationManager::class, ['ownerRecord' => $run, 'pageClass' => ViewEvalRun::class])
            ->callTableAction('right', $result);

        $this->assertSame(EvalVerdict::Pass, $result->fresh()->teacher_verdict);
        $this->get('/admin/checks/'.$run->id)->assertOk()->assertSee('Not enough verdicts looked at yet: 1 of 20.');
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
