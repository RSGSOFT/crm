<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\GroupReplyMode;
use App\Enums\KnowledgeStatus;
use App\Filament\Resources\Bots\Pages\EditBot;
use App\Filament\Resources\Bots\Pages\TeachBot;
use App\Filament\Resources\KnowledgeDocuments\Pages\CreateKnowledgeDocument;
use App\Filament\Resources\KnowledgeDocuments\Pages\EditKnowledgeDocument;
use App\Filament\Resources\KnowledgeDocuments\Pages\ListKnowledgeDocuments;
use App\Knowledge\Retriever;
use App\Models\Bot;
use App\Models\BotRelease;
use App\Models\KnowledgeDocument;
use App\Models\User;
use App\Releases\ReleaseManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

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
        $this->get('/admin/bots')->assertRedirect('/admin/login');
    }

    public function test_a_person_with_no_workspace_cannot_open_the_panel(): void
    {
        $this->actingAs(User::factory()->create())->get('/admin/bots')->assertForbidden();
    }

    public function test_a_member_sees_only_the_bots_of_their_workspace_and_never_a_token(): void
    {
        $response = $this->actingAs($this->member())->get('/admin/bots');

        $response->assertOk()->assertSee('Tea support')->assertDontSee('Foreign shop');
        $response->assertDontSee('TEST-TOKEN')->assertDontSee('test-secret');

        $this->get('/admin/bots/'.$this->bot->uuid.'/edit')->assertOk()->assertDontSee('TEST-TOKEN')->assertDontSee('test-secret');
        $this->get('/admin/bots/'.$this->foreignBot->uuid.'/edit')->assertNotFound();
        $this->get('/admin/bots/'.$this->foreignBot->uuid.'/teach')->assertNotFound();
    }

    public function test_a_platform_admin_sees_every_workspace(): void
    {
        $admin = User::factory()->create();
        $admin->forceFill(['is_platform_admin' => true])->save();

        $this->actingAs($admin)->get('/admin/bots')->assertOk()->assertSee('Tea support')->assertSee('Foreign shop');
    }

    public function test_an_operator_works_tickets_and_does_not_see_the_bot_screens(): void
    {
        $this->actingAs($this->member(role: 'operator'));

        $this->get('/panel/tickets')->assertOk();
        $this->get('/admin/clients')->assertOk();

        foreach (['bots', 'knowledge-documents', 'test-questions', 'checks', 'bots/'.$this->bot->uuid.'/teach'] as $path) {
            $this->get('/admin/'.$path)->assertForbidden();
        }

        $this->get('/panel/chats')->assertForbidden();
    }

    public function test_the_ceo_can_look_but_not_change_anything(): void
    {
        $this->actingAs($this->member(role: 'ceo'));

        $this->get('/panel/tickets')->assertOk();
        $this->get('/admin/clients/create')->assertForbidden();

        $this->get('/admin/bots')->assertOk()->assertSee('Tea support');
        $this->get('/admin/bots/'.$this->bot->uuid.'/edit')->assertForbidden();
        $this->get('/admin/bots/'.$this->bot->uuid.'/teach')->assertForbidden();
        $this->get('/admin/knowledge-documents/create')->assertForbidden();
    }

    public function test_bot_settings_are_saved_and_empty_fields_fall_back_to_the_platform_default(): void
    {
        $this->bot->update(['model' => 'claude-sonnet-5-5']);
        $this->actingAs($this->member());

        Livewire::test(EditBot::class, ['record' => $this->bot->getRouteKey()])
            ->fillForm([
                'name' => 'Tea helper',
                'model' => '',
                'group_reply_mode' => GroupReplyMode::Always->value,
                'enabled_tools' => ['send_file', 'create_lead'],
                'handoff_chat_id' => '-100500',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $bot = $this->bot->fresh();
        $this->assertSame('Tea helper', $bot->name);
        $this->assertNull($bot->model);
        $this->assertSame(GroupReplyMode::Always, $bot->group_reply_mode);
        $this->assertSame(['create_lead', 'send_file'], $bot->enabledToolNames());
        $this->assertSame('-100500', $bot->handoff_chat_id);
        $this->assertSame('123456:TEST-TOKEN', $bot->token, 'Saving settings must not touch the token.');

        Livewire::test(EditBot::class, ['record' => $this->bot->getRouteKey()])
            ->fillForm(['handoff_chat_id' => '@operators'])
            ->call('save')
            ->assertHasFormErrors(['handoff_chat_id']);
    }

    public function test_saving_on_the_teach_page_changes_only_the_draft(): void
    {
        $this->actingAs($this->member());

        Livewire::test(TeachBot::class, ['record' => $this->bot->getRouteKey()])
            ->assertFormSet(['system_prompt' => 'Live instructions.'])
            ->fillForm(['system_prompt' => 'New draft instructions.'])
            ->call('save')
            ->assertHasNoFormErrors();

        $bot = $this->bot->fresh();
        $this->assertSame('Live instructions.', $bot->publishedPrompt()->system_prompt);
        $this->assertSame('New draft instructions.', $bot->draftPrompt()->system_prompt);
        $this->assertSame(0, BotRelease::count());
    }

    public function test_a_person_who_may_publish_makes_the_prompt_and_knowledge_live_and_can_undo_it(): void
    {
        $user = $this->member();
        $this->actingAs($user);
        KnowledgeDocument::create([
            'workspace_id' => $this->bot->workspace_id, 'bot_id' => $this->bot->id, 'title' => 'Доставка', 'content' => 'Доставка три дня.',
        ]);
        app(ReleaseManager::class)->publish($this->bot);

        KnowledgeDocument::first()->update(['content' => 'Доставка один день.']);

        Livewire::test(TeachBot::class, ['record' => $this->bot->getRouteKey()])
            ->assertSee('Knowledge, new or changed: Доставка')
            ->fillForm(['system_prompt' => 'Second instructions.'])
            ->callAction('publish', ['note' => 'Faster delivery'])
            ->assertHasNoActionErrors();

        $bot = $this->bot->fresh();
        $release = $bot->currentRelease;
        $this->assertSame('Second instructions.', $bot->publishedPrompt()->system_prompt);
        $this->assertSame(2, $release->number);
        $this->assertSame($user->id, $release->published_by);
        $this->assertSame('Faster delivery', $release->note);
        $this->assertCount(1, app(Retriever::class)->search($bot, 'один день'));

        $first = BotRelease::where('number', 1)->sole();

        Livewire::test(TeachBot::class, ['record' => $this->bot->getRouteKey()])
            ->callAction('rollback', ['release_id' => $first->id, 'note' => 'Wrong'])
            ->assertHasNoActionErrors();

        $bot = $this->bot->fresh();
        $this->assertSame('Live instructions.', $bot->publishedPrompt()->system_prompt);
        $this->assertCount(1, app(Retriever::class)->search($bot, 'три дня'));
        $this->assertSame(3, $bot->currentRelease->number);
    }

    public function test_publishing_from_a_stale_page_is_refused(): void
    {
        $this->actingAs($this->member());

        $page = Livewire::test(TeachBot::class, ['record' => $this->bot->getRouteKey()])
            ->fillForm(['system_prompt' => 'From the stale page.']);

        // Someone else publishes while the page is open.
        app(ReleaseManager::class)->draft($this->bot)->update(['system_prompt' => 'From a colleague.']);
        app(ReleaseManager::class)->publish($this->bot);

        $page->callAction('publish', ['note' => 'Mine']);

        $this->assertSame('From a colleague.', $this->bot->fresh()->publishedPrompt()->system_prompt);
        $this->assertSame(1, BotRelease::count());
    }

    public function test_a_knowledge_document_is_created_as_a_draft_in_the_workspace_of_its_bot(): void
    {
        $user = $this->member();
        $this->actingAs($user);

        Livewire::test(CreateKnowledgeDocument::class)
            ->fillForm(['bot_id' => $this->bot->id, 'title' => 'Гарантия', 'content' => 'Гарантия 12 месяцев.'])
            ->call('create')
            ->assertHasNoFormErrors();

        $document = KnowledgeDocument::sole();
        $this->assertSame($this->bot->workspace_id, $document->workspace_id);
        $this->assertSame($this->bot->id, $document->bot_id);
        $this->assertSame($user->id, $document->created_by);
        $this->assertSame(KnowledgeStatus::Draft, $document->status);
        $this->assertSame([], app(Retriever::class)->search($this->bot, 'гарантия'));

        Livewire::test(CreateKnowledgeDocument::class)
            ->fillForm(['bot_id' => $this->foreignBot->id, 'title' => 'Чужой', 'content' => 'Текст.'])
            ->call('create')
            ->assertHasFormErrors(['bot_id']);

        $this->assertSame(1, KnowledgeDocument::count());
    }

    public function test_editing_a_live_document_keeps_the_old_text_live_and_cannot_move_it_to_another_bot(): void
    {
        $this->actingAs($this->member());
        $document = KnowledgeDocument::create([
            'workspace_id' => $this->bot->workspace_id, 'bot_id' => $this->bot->id, 'title' => 'Часы', 'content' => 'Работаем с 9 до 18.',
        ]);
        app(ReleaseManager::class)->publish($this->bot);

        Livewire::test(EditKnowledgeDocument::class, ['record' => $document->getRouteKey()])
            ->fillForm(['content' => 'Работаем круглосуточно.'])
            ->call('save')
            ->assertHasNoFormErrors();

        $document->refresh();
        $this->assertSame('Работаем круглосуточно.', $document->content);
        $this->assertCount(1, app(Retriever::class)->search($this->bot, 'до 18'));

        // A forged bot id posted with the form never moves the document.
        Livewire::test(EditKnowledgeDocument::class, ['record' => $document->getRouteKey()])
            ->fillForm(['title' => 'Часы работы', 'bot_id' => $this->foreignBot->id])
            ->call('save');

        $document->refresh();
        $this->assertSame($this->bot->id, $document->bot_id);
        $this->assertSame($this->bot->workspace_id, $document->workspace_id);

        Livewire::test(ListKnowledgeDocuments::class)
            ->assertSee('Live, edited')
            ->callTableAction('archive', $document)
            ->assertTableActionHidden('delete', $document);

        $this->assertTrue($document->fresh()->archive_requested);

        $draft = KnowledgeDocument::create([
            'workspace_id' => $this->bot->workspace_id, 'bot_id' => $this->bot->id, 'title' => 'Черновик', 'content' => 'Текст.',
        ]);

        Livewire::test(ListKnowledgeDocuments::class)->callTableAction('delete', $draft);

        $this->assertNull($draft->fresh());
        $this->assertNotNull($document->fresh());
    }

    public function test_documents_of_another_workspace_are_not_listed_or_opened(): void
    {
        $this->actingAs($this->member());
        $foreign = KnowledgeDocument::create([
            'workspace_id' => $this->foreignBot->workspace_id, 'bot_id' => $this->foreignBot->id, 'title' => 'Чужой документ', 'content' => 'Текст.',
        ]);

        $this->get('/admin/knowledge-documents')->assertOk()->assertDontSee('Чужой документ');
        $this->get('/admin/knowledge-documents/'.$foreign->id.'/edit')->assertNotFound();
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

    private function member(string $role = 'admin'): User
    {
        $user = User::factory()->create();
        $user->workspaces()->attach($this->bot->workspace_id, ['role' => $role]);

        return $user;
    }
}
