<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\GroupReplyMode;
use App\Enums\KnowledgeStatus;
use App\Knowledge\Retriever;
use App\Livewire\Panel\Bots\Settings as BotSettings;
use App\Livewire\Panel\Bots\Teach as BotTeach;
use App\Livewire\Panel\Knowledge\Form as KnowledgeForm;
use App\Livewire\Panel\Knowledge\Index as KnowledgeIndex;
use App\Models\Bot;
use App\Models\BotRelease;
use App\Models\KnowledgeDocument;
use App\Models\User;
use App\Releases\ReleaseManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * The bot's screens of the panel: bots, their settings, teaching and releases, knowledge.
 */
class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    private Bot $bot;

    private Bot $foreignBot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bot = Bot::factory()->withPublishedPrompt('Live instructions.')->create(['name' => 'Tea support']);
        $this->foreignBot = Bot::factory()->withPublishedPrompt()->create(['name' => 'Foreign shop']);
    }

    public function test_a_guest_is_sent_to_the_login_page(): void
    {
        $this->get('/panel/bots')->assertRedirect('/panel/login');
        $this->get('/panel/bots/'.$this->bot->uuid.'/teach')->assertRedirect('/panel/login');
        $this->get('/panel/knowledge')->assertRedirect('/panel/login');
    }

    public function test_a_person_with_no_workspace_cannot_open_the_panel(): void
    {
        $this->actingAs(User::factory()->create())->get('/panel/bots')->assertForbidden();
    }

    public function test_a_member_sees_only_the_bots_of_their_workspace_and_never_a_token(): void
    {
        $response = $this->actingAs($this->member())->get('/panel/bots');

        $response->assertOk()->assertSee('Tea support')->assertDontSee('Foreign shop');
        $response->assertDontSee('TEST-TOKEN')->assertDontSee('test-secret');

        foreach (['edit', 'teach', 'test'] as $page) {
            $this->get('/panel/bots/'.$this->bot->uuid.'/'.$page)->assertOk()->assertDontSee('TEST-TOKEN')->assertDontSee('test-secret');
            $this->get('/panel/bots/'.$this->foreignBot->uuid.'/'.$page)->assertNotFound();
        }

        // The address carries the uuid, never the number of the bot.
        $this->get('/panel/bots/'.$this->bot->id.'/edit')->assertNotFound();
    }

    public function test_a_platform_admin_sees_every_workspace(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_platform_admin' => true])->save();

        $this->actingAs($admin)->get('/panel/bots')->assertOk()->assertSee('Tea support')->assertSee('Foreign shop');
    }

    public function test_an_operator_works_tickets_and_does_not_see_the_bot_screens(): void
    {
        $document = $this->document('Часы', 'Работаем с 9 до 18.');
        $this->actingAs($this->member(role: 'operator'));

        $this->get('/panel/tickets')->assertOk();
        $this->get('/panel/clients')->assertOk();
        $this->get('/panel/contacts')->assertOk();

        foreach ([
            'bots', 'knowledge', 'knowledge/create', 'knowledge/'.$document->id.'/edit', 'test-questions', 'test-questions/create', 'checks', 'files',
            'bots/'.$this->bot->uuid.'/teach', 'bots/'.$this->bot->uuid.'/edit', 'bots/'.$this->bot->uuid.'/test',
        ] as $path) {
            $this->get('/panel/'.$path)->assertForbidden();
        }

        // Not only the pages: a call sent straight to a component is refused too.
        Livewire::test(KnowledgeIndex::class)->assertForbidden();
        Livewire::test(BotSettings::class, ['bot' => $this->bot->uuid])->assertForbidden();

        $this->get('/panel/chats')->assertOk();
    }

    public function test_the_ceo_can_look_but_not_change_anything(): void
    {
        $document = $this->document('Часы', 'Работаем с 9 до 18.');
        app(ReleaseManager::class)->publish($this->bot);
        $this->actingAs($this->member(role: 'ceo'));

        $this->get('/panel/tickets')->assertOk();
        $this->get('/panel/clients/create')->assertForbidden();

        $this->get('/panel/bots')->assertOk()->assertSee('Tea support')->assertDontSee('/teach')->assertDontSee('/edit');
        $this->get('/panel/bots/'.$this->bot->uuid.'/edit')->assertForbidden();
        $this->get('/panel/bots/'.$this->bot->uuid.'/teach')->assertForbidden();
        $this->get('/panel/knowledge')->assertOk()->assertSee('Часы')->assertDontSee('Remove from search')->assertDontSee('Add a document');
        $this->get('/panel/knowledge/create')->assertForbidden();
        $this->get('/panel/knowledge/'.$document->id.'/edit')->assertForbidden();

        Livewire::test(KnowledgeIndex::class)->call('archive', $document->id)->assertForbidden();
        Livewire::test(KnowledgeIndex::class)->call('delete', $document->id)->assertForbidden();

        $this->assertFalse($document->fresh()->archive_requested);
    }

    public function test_bot_settings_are_saved_and_empty_fields_fall_back_to_the_platform_default(): void
    {
        $this->bot->update(['model' => 'claude-sonnet-5-5', 'max_history' => 30]);
        $this->actingAs($this->member());

        Livewire::test(BotSettings::class, ['bot' => $this->bot->uuid])
            ->assertSet('model', 'claude-sonnet-5-5')
            ->assertSet('maxHistory', '30')
            ->assertSee('create_lead')
            ->set('name', 'Tea helper')
            ->set('model', '')
            ->set('maxHistory', '')
            ->set('groupReplyMode', GroupReplyMode::Always->value)
            ->set('enabledTools', ['send_file', 'create_lead'])
            ->set('handoffChatId', '-100500')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Saved');

        $bot = $this->bot->fresh();
        $this->assertSame('Tea helper', $bot->name);
        $this->assertNull($bot->model);
        $this->assertNull($bot->max_history);
        $this->assertSame(GroupReplyMode::Always, $bot->group_reply_mode);
        $this->assertSame(['create_lead', 'send_file'], $bot->enabledToolNames());
        $this->assertSame('-100500', $bot->handoff_chat_id);
        $this->assertSame('123456:TEST-TOKEN', $bot->token, 'Saving settings must not touch the token.');

        Livewire::test(BotSettings::class, ['bot' => $this->bot->uuid])
            ->set('handoffChatId', '@operators')
            ->call('save')
            ->assertHasErrors(['handoffChatId']);

        Livewire::test(BotSettings::class, ['bot' => $this->bot->uuid])
            ->set('groupReplyMode', '')
            ->set('handoffChatId', '')
            ->set('isActive', false)
            ->call('save')
            ->assertHasNoErrors();

        $bot = $this->bot->fresh();
        $this->assertNull($bot->group_reply_mode);
        $this->assertNull($bot->handoff_chat_id);
        $this->assertFalse($bot->is_active);

        foreach ([['name', ''], ['maxHistory', '1'], ['maxHistory', 'many'], ['groupReplyMode', 'sometimes'], ['listenVoice', '2'], ['enabledTools', ['no_such_tool']]] as [$field, $value]) {
            Livewire::test(BotSettings::class, ['bot' => $this->bot->uuid])->set($field, $value)->call('save')->assertHasErrors();
        }

        $this->assertSame('Tea helper', $this->bot->fresh()->name);
    }

    public function test_saving_on_the_teach_page_changes_only_the_draft(): void
    {
        $this->actingAs($this->member());

        Livewire::test(BotTeach::class, ['bot' => $this->bot->uuid])
            ->assertSet('systemPrompt', 'Live instructions.')
            ->assertSee('Nothing is waiting. The live bot has every change.')
            ->set('systemPrompt', 'New draft instructions.')
            ->call('addExample')
            ->set('examples.0.user', 'Salom')
            ->set('examples.0.assistant', 'Assalomu alaykum!')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Draft saved. The live bot has not changed.')
            ->assertSee('Instructions: the saved draft differs from the live version');

        $bot = $this->bot->fresh();
        $this->assertSame('Live instructions.', $bot->publishedPrompt()->system_prompt);
        $this->assertSame('New draft instructions.', $bot->draftPrompt()->system_prompt);
        $this->assertSame([['user' => 'Salom', 'assistant' => 'Assalomu alaykum!']], $bot->draftPrompt()->examples);
        $this->assertSame(0, BotRelease::count());

        Livewire::test(BotTeach::class, ['bot' => $this->bot->uuid])
            ->assertSet('examples.0.user', 'Salom')
            ->call('removeExample', 0)
            ->set('systemPrompt', '   ')
            ->call('save')
            ->assertHasErrors(['systemPrompt']);

        $this->assertSame('New draft instructions.', $this->bot->fresh()->draftPrompt()->system_prompt, 'An empty prompt is never saved.');
    }

    public function test_a_person_who_may_publish_makes_the_prompt_and_knowledge_live_and_can_undo_it(): void
    {
        $user = $this->member();
        $this->actingAs($user);
        $this->document('Доставка', 'Доставка три дня.');
        app(ReleaseManager::class)->publish($this->bot);

        KnowledgeDocument::first()->update(['content' => 'Доставка один день.']);

        Livewire::test(BotTeach::class, ['bot' => $this->bot->uuid])
            ->assertSee('Knowledge, new or changed: Доставка')
            ->set('systemPrompt', 'Second instructions.')
            ->set('note', 'Faster delivery')
            ->call('publish')
            ->assertHasNoErrors()
            ->assertSee('Release 2 is live.')
            ->assertSet('note', '')
            ->assertSee('Faster delivery');

        $bot = $this->bot->fresh();
        $release = $bot->currentRelease;
        $this->assertSame('Second instructions.', $bot->publishedPrompt()->system_prompt);
        $this->assertSame(2, $release->number);
        $this->assertSame($user->id, $release->published_by);
        $this->assertSame('Faster delivery', $release->note);
        $this->assertCount(1, app(Retriever::class)->search($bot, 'один день'));

        $first = BotRelease::where('number', 1)->sole();

        Livewire::test(BotTeach::class, ['bot' => $this->bot->uuid])
            ->assertSet('rollbackTo', (string) $first->id)
            ->set('rollbackNote', 'Wrong')
            ->call('rollback')
            ->assertHasNoErrors()
            ->assertSee('The bot is back at release 1. Your drafts were kept.');

        $bot = $this->bot->fresh();
        $this->assertSame('Live instructions.', $bot->publishedPrompt()->system_prompt);
        $this->assertCount(1, app(Retriever::class)->search($bot, 'три дня'));
        $this->assertSame(3, $bot->currentRelease->number);
        $this->assertSame('Wrong', $bot->currentRelease->note);
    }

    public function test_publishing_with_nothing_new_and_undoing_to_a_foreign_release_change_nothing(): void
    {
        $this->actingAs($this->member());
        app(ReleaseManager::class)->draft($this->foreignBot)->update(['system_prompt' => 'Foreign second.']);
        $foreignRelease = app(ReleaseManager::class)->publish($this->foreignBot);

        Livewire::test(BotTeach::class, ['bot' => $this->bot->uuid])
            ->call('publish')
            ->assertSee('There is nothing new to publish.');

        $this->assertSame(0, $this->bot->releases()->count());

        Livewire::test(BotTeach::class, ['bot' => $this->bot->uuid])
            ->set('rollbackTo', (string) $foreignRelease->id)
            ->assertSet('rollbackTo', '')
            ->call('rollback')
            ->assertHasErrors(['rollbackTo']);

        $this->assertSame('Live instructions.', $this->bot->fresh()->publishedPrompt()->system_prompt);
        $this->assertSame(1, BotRelease::count());
    }

    public function test_publishing_from_a_stale_page_is_refused(): void
    {
        $this->actingAs($this->member());

        $page = Livewire::test(BotTeach::class, ['bot' => $this->bot->uuid])
            ->set('systemPrompt', 'From the stale page.');

        // Someone else publishes while the page is open.
        app(ReleaseManager::class)->draft($this->bot)->update(['system_prompt' => 'From a colleague.']);
        app(ReleaseManager::class)->publish($this->bot);

        $page->set('note', 'Mine')
            ->call('publish')
            ->assertSee('Someone else has published in the meantime. Reload the page and check the changes again.');

        $this->assertSame('From a colleague.', $this->bot->fresh()->publishedPrompt()->system_prompt);
        $this->assertSame(1, BotRelease::count());

        // The same guard stands in front of "Undo release".
        $first = BotRelease::sole();
        $stale = Livewire::test(BotTeach::class, ['bot' => $this->bot->uuid]);
        app(ReleaseManager::class)->draft($this->bot)->update(['system_prompt' => 'Third.']);
        app(ReleaseManager::class)->publish($this->bot);

        $stale->set('rollbackTo', (string) $first->id)->call('rollback')
            ->assertSee('Someone else has published in the meantime. Reload the page and check the changes again.');

        $this->assertSame('Third.', $this->bot->fresh()->publishedPrompt()->system_prompt);
    }

    public function test_a_knowledge_document_is_created_as_a_draft_in_the_workspace_of_its_bot(): void
    {
        $user = $this->member();
        $this->actingAs($user);

        Livewire::test(KnowledgeForm::class)
            ->set('bot', (string) $this->bot->id)
            ->set('title', 'Гарантия')
            ->set('content', 'Гарантия 12 месяцев.')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect('/panel/knowledge');

        $document = KnowledgeDocument::sole();
        $this->assertSame($this->bot->workspace_id, $document->workspace_id);
        $this->assertSame($this->bot->id, $document->bot_id);
        $this->assertSame($user->id, $document->created_by);
        $this->assertSame(KnowledgeStatus::Draft, $document->status);
        $this->assertSame([], app(Retriever::class)->search($this->bot, 'гарантия'));

        Livewire::test(KnowledgeForm::class)
            ->set('bot', (string) $this->foreignBot->id)
            ->set('title', 'Чужой')
            ->set('content', 'Текст.')
            ->call('save')
            ->assertHasErrors(['bot']);

        Livewire::test(KnowledgeForm::class)->set('bot', (string) $this->bot->id)->set('title', '')->set('content', '')->call('save')->assertHasErrors(['title', 'content']);

        $this->assertSame(1, KnowledgeDocument::count());
    }

    public function test_editing_a_live_document_keeps_the_old_text_live_and_cannot_move_it_to_another_bot(): void
    {
        $this->actingAs($this->member());
        $document = $this->document('Часы', 'Работаем с 9 до 18.');
        app(ReleaseManager::class)->publish($this->bot);

        Livewire::test(KnowledgeIndex::class)->assertSee('Live')->assertDontSee('Live, edited');

        Livewire::test(KnowledgeForm::class, ['document' => $document->id])
            ->assertSet('content', 'Работаем с 9 до 18.')
            ->set('content', 'Работаем круглосуточно.')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Draft saved. The bot uses the new text after');

        $document->refresh();
        $this->assertSame('Работаем круглосуточно.', $document->content);
        $this->assertCount(1, app(Retriever::class)->search($this->bot, 'до 18'));

        // A forged bot id posted with the form never moves the document.
        Livewire::test(KnowledgeForm::class, ['document' => $document->id])
            ->set('title', 'Часы работы')
            ->set('bot', (string) $this->foreignBot->id)
            ->call('save');

        $document->refresh();
        $this->assertSame('Часы работы', $document->title);
        $this->assertSame($this->bot->id, $document->bot_id);
        $this->assertSame($this->bot->workspace_id, $document->workspace_id);

        Livewire::test(KnowledgeIndex::class)
            ->assertSee('Live, edited')
            ->call('archive', $document->id)
            ->assertSee('Will be removed')
            ->assertSee('Keep in search');

        $this->assertTrue($document->fresh()->archive_requested);

        // A document that was live is never deleted, from the list or from its page.
        Livewire::test(KnowledgeIndex::class)->call('delete', $document->id)->assertForbidden();
        Livewire::test(KnowledgeForm::class, ['document' => $document->id])->call('delete')->assertForbidden();

        Livewire::test(KnowledgeIndex::class)->call('restore', $document->id)->assertSee('Live, edited');
        $this->assertFalse($document->fresh()->archive_requested);

        $draft = $this->document('Черновик', 'Текст.');

        Livewire::test(KnowledgeIndex::class)->assertSee('Draft')->call('delete', $draft->id);

        $this->assertNull($draft->fresh());
        $this->assertNotNull($document->fresh());
    }

    public function test_a_removed_document_comes_back_as_a_draft(): void
    {
        $this->actingAs($this->member());
        $document = $this->document('Акция', 'Скидка 10%.');
        app(ReleaseManager::class)->publish($this->bot);
        $document->update(['archive_requested' => true]);
        app(ReleaseManager::class)->publish($this->bot);

        $this->assertSame(KnowledgeStatus::Archived, $document->fresh()->status);
        Livewire::test(KnowledgeIndex::class)->assertSee('Removed')->call('restore', $document->id);
        $this->assertSame(KnowledgeStatus::Draft, $document->fresh()->status);

        $document->update(['status' => KnowledgeStatus::Archived]);
        Livewire::test(KnowledgeForm::class, ['document' => $document->id])->set('content', 'Скидка 15%.')->call('save')->assertHasNoErrors();

        $this->assertSame(KnowledgeStatus::Draft, $document->fresh()->status);
        $this->assertSame([], app(Retriever::class)->search($this->bot, 'скидка'), 'Nothing is live before "Make live".');
    }

    public function test_documents_of_another_workspace_are_not_listed_or_opened(): void
    {
        $this->actingAs($this->member());
        $foreign = KnowledgeDocument::create([
            'workspace_id' => $this->foreignBot->workspace_id, 'bot_id' => $this->foreignBot->id, 'title' => 'Чужой документ', 'content' => 'Текст.',
        ]);
        $shared = KnowledgeDocument::create(['workspace_id' => $this->bot->workspace_id, 'title' => 'Общий документ', 'content' => 'Текст.']);
        $own = $this->document('Свой документ', 'Текст.');

        $this->get('/panel/knowledge')->assertOk()->assertSee('Свой документ')->assertDontSee('Чужой документ')->assertDontSee('Общий документ');
        $this->get('/panel/knowledge/'.$foreign->id.'/edit')->assertNotFound();
        $this->get('/panel/knowledge/'.$shared->id.'/edit')->assertNotFound();

        Livewire::test(KnowledgeIndex::class)->call('archive', $foreign->id)->assertNotFound();
        Livewire::test(KnowledgeIndex::class)->call('delete', $foreign->id)->assertNotFound();
        Livewire::test(KnowledgeIndex::class)->set('search', 'Свой')->assertSee('Свой документ');
        Livewire::test(KnowledgeIndex::class)->set('search', 'нет такого')->assertDontSee('Свой документ')->assertSee('No documents match.');
        Livewire::test(KnowledgeIndex::class)->set('bot', (string) $this->foreignBot->id)->assertDontSee('Свой документ')->assertDontSee('Чужой документ');

        $this->assertNotNull($foreign->fresh());
        $this->assertNotNull($own->fresh());
    }

    public function test_the_old_addresses_lead_to_the_new_panel(): void
    {
        $document = $this->document('Часы', 'Работаем с 9 до 18.');

        $this->get('/admin')->assertRedirect('/panel');
        $this->get('/admin/login')->assertRedirect('/panel/login');
        $this->get('/admin/bots')->assertRedirect('/panel/bots');
        $this->get('/admin/knowledge-documents')->assertRedirect('/panel/knowledge');
        $this->get('/admin/knowledge-documents/create')->assertRedirect('/panel/knowledge/create');
        $this->get('/admin/knowledge-documents/'.$document->id.'/edit')->assertRedirect('/panel/knowledge/'.$document->id.'/edit');
        $this->get('/admin/test-questions')->assertRedirect('/panel/test-questions');
        $this->get('/admin/test-questions/7/edit')->assertRedirect('/panel/test-questions/7/edit');
        $this->get('/admin/checks')->assertRedirect('/panel/checks');
        $this->get('/admin/checks/7')->assertRedirect('/panel/checks/7');
        $this->get('/admin/files')->assertRedirect('/panel/files');
        $this->get('/admin/settings/webhook')->assertRedirect('/panel/settings/webhook');

        foreach (['edit', 'teach', 'test'] as $page) {
            $this->get('/admin/bots/'.$this->bot->uuid.'/'.$page)->assertRedirect('/panel/bots/'.$this->bot->uuid.'/'.$page);
        }

        $this->get('/admin/bots/'.$this->bot->uuid.'/delete')->assertNotFound();
    }

    public function test_make_user_creates_a_member_and_an_admin(): void
    {
        $slug = $this->bot->workspace->slug;

        $this->artisan('platform:make-user', ['email' => 'Teacher@Example.uz', '--name' => 'Dilnoza', '--workspace' => $slug, '--role' => 'admin'])
            ->expectsQuestion('Password (at least 10 characters)', 'correct horse battery')
            ->expectsOutputToContain('admin')
            ->assertSuccessful();

        $teacher = User::where('email', 'teacher@example.uz')->sole();
        $this->assertTrue(Hash::check('correct horse battery', $teacher->password));
        $this->assertFalse($teacher->is_platform_admin);
        $this->assertTrue($teacher->canPublish($this->bot->workspace_id));
        $this->assertFalse($teacher->canSee($this->foreignBot->workspace_id));

        $this->artisan('platform:make-user', ['email' => 'boss@example.uz', '--name' => 'Boss', '--admin' => true])
            ->expectsQuestion('Password (at least 10 characters)', 'short')
            ->assertFailed();
        $this->artisan('platform:make-user', ['email' => 'nobody@example.uz', '--name' => 'Nobody'])->assertFailed();
        $this->artisan('platform:make-user', ['email' => 'x@example.uz', '--workspace' => 'no-such'])->assertFailed();
        $this->artisan('platform:make-user', ['email' => 'not-an-email'])->assertFailed();

        $this->assertSame(1, User::count());

        $this->artisan('platform:make-user', ['email' => 'teacher@example.uz', '--admin' => true])->assertSuccessful();
        $this->assertTrue($teacher->fresh()->is_platform_admin);
    }

    private function document(string $title, string $content): KnowledgeDocument
    {
        return KnowledgeDocument::create([
            'workspace_id' => $this->bot->workspace_id, 'bot_id' => $this->bot->id, 'title' => $title, 'content' => $content,
        ]);
    }

    private function member(string $role = 'admin'): User
    {
        $user = User::factory()->create();
        $user->workspaces()->attach($this->bot->workspace_id, ['role' => $role]);

        return $user;
    }
}
