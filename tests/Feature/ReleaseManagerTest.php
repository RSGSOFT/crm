<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\KnowledgeStatus;
use App\Enums\ReleaseKind;
use App\Knowledge\Retriever;
use App\Models\Bot;
use App\Models\BotPromptVersion;
use App\Models\BotRelease;
use App\Models\KnowledgeDocument;
use App\Models\Message;
use App\Models\User;
use App\Releases\Exceptions\NothingToPublish;
use App\Releases\Exceptions\NothingToRollBack;
use App\Releases\Exceptions\ReleaseConflict;
use App\Releases\ReleaseManager;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LogicException;
use Tests\Support\FakesBotProviders;
use Tests\TestCase;

class ReleaseManagerTest extends TestCase
{
    use FakesBotProviders;
    use RefreshDatabase;

    private ReleaseManager $releases;

    private Bot $bot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->releases = app(ReleaseManager::class);
        $this->bot = Bot::factory()->withPublishedPrompt('Version one.')->create(['enabled_tools' => ['search_knowledge']]);
    }

    public function test_the_draft_starts_as_a_copy_of_the_live_prompt_and_is_reused(): void
    {
        $user = User::factory()->create();

        $draft = $this->releases->draft($this->bot, $user);

        $this->assertTrue($draft->isDraft());
        $this->assertSame(2, $draft->version);
        $this->assertSame('Version one.', $draft->system_prompt);
        $this->assertSame($user->id, $draft->created_by);
        $this->assertSame($this->bot->publishedPrompt()->id, $draft->based_on_version_id);
        $this->assertSame($draft->id, $this->releases->draft($this->bot)->id);
        $this->assertTrue($this->releases->changes($this->bot)->isEmpty(), 'An unedited draft is not a change.');
    }

    public function test_editing_a_draft_does_not_change_the_live_bot_until_it_is_published(): void
    {
        $this->releases->draft($this->bot)->update(['system_prompt' => 'Version two.']);
        $this->document('Доставка', 'Доставка занимает три дня.');

        $this->assertSame('Version one.', $this->bot->fresh()->publishedPrompt()->system_prompt);
        $this->assertSame([], app(Retriever::class)->search($this->bot, 'доставка'));
        $this->assertSame(2, $this->releases->changes($this->bot)->count());
    }

    public function test_one_release_makes_the_prompt_and_the_knowledge_live_together(): void
    {
        $user = User::factory()->create();
        $this->releases->draft($this->bot)->update(['system_prompt' => 'Version two.']);
        $document = $this->document('Доставка', 'Доставка занимает три дня.');

        $release = $this->releases->publish($this->bot, $user, 'Added delivery');

        $bot = $this->bot->fresh();
        $this->assertSame('Version two.', $bot->publishedPrompt()->system_prompt);
        $this->assertNull($bot->draftPrompt());
        $this->assertSame($release->id, $bot->current_release_id);
        $this->assertSame(1, $release->number);
        $this->assertSame(ReleaseKind::Publish, $release->kind);
        $this->assertSame($user->id, $release->published_by);
        $this->assertSame('Added delivery', $release->note);

        $document->refresh();
        $this->assertSame(KnowledgeStatus::Published, $document->status);
        $this->assertSame([$document->id => $document->published_revision_id], $release->knowledge);
        $this->assertSame('Доставка занимает три дня.', $document->publishedRevision->body);
        $this->assertCount(1, app(Retriever::class)->search($bot, 'доставка'));
        $this->assertTrue($this->releases->changes($bot)->isEmpty());
    }

    public function test_publishing_with_no_changes_is_refused(): void
    {
        $this->expectException(NothingToPublish::class);

        $this->releases->publish($this->bot);
    }

    public function test_a_published_prompt_version_can_never_be_edited(): void
    {
        $this->expectException(LogicException::class);

        $this->bot->publishedPrompt()->update(['system_prompt' => 'Quietly changed.']);
    }

    public function test_an_edited_document_goes_live_only_at_the_next_release_and_keeps_its_history(): void
    {
        $document = $this->document('Часы работы', 'Работаем с 9 до 18.');
        $this->releases->publish($this->bot);

        $document->update(['content' => 'Работаем круглосуточно.']);

        $this->assertCount(1, app(Retriever::class)->search($this->bot, 'до 18'));
        $this->assertSame([$document->id], array_map(fn ($d): int => $d->id, $this->releases->changes($this->bot)->toPublish));

        $this->releases->publish($this->bot);

        $this->assertSame([], app(Retriever::class)->search($this->bot, 'до 18'));
        $this->assertCount(1, app(Retriever::class)->search($this->bot, 'круглосуточно'));
        $this->assertSame([1, 2], $document->revisions()->orderBy('revision')->pluck('revision')->all());
    }

    public function test_a_document_marked_for_removal_leaves_search_at_the_next_release(): void
    {
        $document = $this->document('Акция', 'Скидка 20% до конца месяца.');
        $this->releases->publish($this->bot);

        $document->update(['archive_requested' => true]);
        $this->assertCount(1, app(Retriever::class)->search($this->bot, 'скидка'));

        $release = $this->releases->publish($this->bot);

        $this->assertSame([], app(Retriever::class)->search($this->bot, 'скидка'));
        $this->assertSame(KnowledgeStatus::Archived, $document->fresh()->status);
        $this->assertSame([], $release->knowledge);
        $this->assertTrue($this->releases->changes($this->bot)->isEmpty(), 'An archived document is not published again.');
    }

    public function test_rollback_restores_both_the_prompt_and_the_knowledge_and_keeps_the_drafts(): void
    {
        $hours = $this->document('Часы работы', 'Работаем с 9 до 18.');
        $first = $this->releases->publish($this->bot);

        $this->releases->draft($this->bot)->update(['system_prompt' => 'Version two.']);
        $hours->update(['content' => 'Работаем круглосуточно.']);
        $promo = $this->document('Акция', 'Скидка 20%.');
        $second = $this->releases->publish($this->bot);

        $rollback = $this->releases->rollback($this->bot, note: 'Wrong hours');

        $bot = $this->bot->fresh();
        $this->assertSame('Version one.', $bot->publishedPrompt()->system_prompt);
        $this->assertCount(1, app(Retriever::class)->search($bot, 'до 18'));
        $this->assertSame([], app(Retriever::class)->search($bot, 'круглосуточно'));
        $this->assertSame([], app(Retriever::class)->search($bot, 'скидка'));
        $this->assertSame(KnowledgeStatus::Draft, $promo->fresh()->status);

        $this->assertSame(ReleaseKind::Rollback, $rollback->kind);
        $this->assertSame(3, $rollback->number);
        $this->assertSame($first->id, $rollback->restored_release_id);
        $this->assertSame($first->knowledge, $rollback->knowledge);
        $this->assertSame($rollback->id, $bot->current_release_id);
        $this->assertSame(3, BotRelease::count());
        $this->assertNotNull($second->fresh(), 'The undone release stays in the history.');

        // The undone edits are still there as drafts, ready to be corrected.
        $this->assertSame('Работаем круглосуточно.', $hours->fresh()->content);
        $changed = array_map(fn ($d): string => $d->title, $this->releases->changes($bot)->toPublish);
        $this->assertSame(['Часы работы', 'Акция'], $changed);
    }

    public function test_rollback_can_return_to_a_chosen_release_and_needs_an_earlier_one(): void
    {
        $document = $this->document('Часы', 'Первая версия.');
        $first = $this->releases->publish($this->bot);
        $document->update(['content' => 'Вторая версия.']);
        $this->releases->publish($this->bot);
        $document->update(['content' => 'Третья версия.']);
        $this->releases->publish($this->bot);

        $this->releases->rollback($this->bot, $first);

        $this->assertCount(1, app(Retriever::class)->search($this->bot, 'первая'));

        $fresh = Bot::factory()->withPublishedPrompt()->create();
        $this->expectException(NothingToRollBack::class);
        $this->releases->rollback($fresh);
    }

    public function test_a_release_of_another_bot_cannot_be_restored(): void
    {
        $other = Bot::factory()->withPublishedPrompt()->create();
        BotPromptVersion::factory()->create(['bot_id' => $other->id, 'workspace_id' => $other->workspace_id, 'version' => 2, 'system_prompt' => 'Other.']);
        $foreign = $this->releases->publish($other);

        $this->document('Часы', 'Текст.');
        $this->releases->publish($this->bot);

        $this->expectException(NothingToRollBack::class);
        $this->releases->rollback($this->bot, $foreign);
    }

    public function test_publishing_is_refused_when_someone_else_published_in_the_meantime(): void
    {
        $this->document('Часы', 'Текст.');
        $seen = (int) $this->bot->current_release_id;
        $this->releases->publish($this->bot, expectedReleaseId: $seen);

        $this->document('Акция', 'Скидка.');

        $this->expectException(ReleaseConflict::class);
        $this->releases->publish($this->bot, expectedReleaseId: $seen);
    }

    public function test_another_bots_documents_are_never_part_of_a_release(): void
    {
        $other = Bot::factory()->withPublishedPrompt()->create(['workspace_id' => $this->bot->workspace_id]);
        $foreign = KnowledgeDocument::create([
            'workspace_id' => $other->workspace_id, 'bot_id' => $other->id, 'title' => 'Чужой', 'content' => 'Чужой текст.',
        ]);
        $this->document('Свой', 'Свой текст.');

        $release = $this->releases->publish($this->bot);

        $this->assertSame(KnowledgeStatus::Draft, $foreign->fresh()->status);
        $this->assertCount(1, $release->knowledge);
    }

    public function test_an_answer_records_the_release_that_was_live(): void
    {
        $this->fakeProviders([$this->claudeText('Здравствуйте!')]);
        $this->document('Часы', 'Работаем с 9 до 18.');
        $release = $this->releases->publish($this->bot);

        $this->postUpdate($this->bot->fresh(), $this->telegramUpdate('Привет'));

        $reply = Message::where('role', 'assistant')->sole();
        $this->assertSame($release->id, $reply->release_id);
        $this->assertSame($release->prompt_version_id, $reply->prompt_version_id);
    }

    public function test_publish_and_rollback_commands(): void
    {
        $this->document('Часы', 'Работаем с 9 до 18.');

        $this->artisan('bots:publish', ['bot' => $this->bot->id, '--dry-run' => true])
            ->expectsOutputToContain('Часы')
            ->assertSuccessful();
        $this->assertSame(0, BotRelease::count());

        $this->artisan('bots:publish', ['bot' => $this->bot->id, '--note' => 'Hours'])->expectsOutputToContain('Release 1')->assertSuccessful();
        $this->artisan('bots:publish', ['bot' => $this->bot->id])->expectsOutputToContain('Nothing to publish')->assertSuccessful();
        $this->artisan('bots:rollback', ['bot' => $this->bot->id])->assertFailed();

        KnowledgeDocument::first()->update(['content' => 'Работаем круглосуточно.']);
        $this->artisan('bots:publish', ['bot' => $this->bot->id])->assertSuccessful();
        $this->artisan('bots:rollback', ['bot' => $this->bot->id, '--list' => true])->expectsOutputToContain('(live)')->assertSuccessful();
        $this->artisan('bots:rollback', ['bot' => $this->bot->id, '--to' => 9])->assertFailed();
        $this->artisan('bots:rollback', ['bot' => $this->bot->id])->expectsOutputToContain('back at release 1')->assertSuccessful();

        $this->assertCount(1, app(Retriever::class)->search($this->bot, 'до 18'));
    }

    public function test_members_see_only_their_workspaces_and_act_by_their_role(): void
    {
        $workspaceId = $this->bot->workspace_id;
        $otherWorkspaceId = Bot::factory()->create()->workspace_id;

        $manager = User::factory()->create();
        $manager->workspaces()->attach($workspaceId, ['role' => 'admin']);
        $ceo = User::factory()->create();
        $ceo->workspaces()->attach($workspaceId, ['role' => 'ceo']);
        $operator = User::factory()->create();
        $operator->workspaces()->attach($workspaceId, ['role' => 'operator']);
        $admin = User::factory()->create();
        $admin->forceFill(['is_platform_admin' => true])->save();

        $this->assertTrue($manager->canSee($workspaceId));
        $this->assertTrue($manager->canTeach($workspaceId));
        $this->assertTrue($manager->canPublish($workspaceId));
        $this->assertTrue($manager->canWorkTickets($workspaceId));
        $this->assertFalse($manager->canSee($otherWorkspaceId));
        $this->assertFalse($manager->canPublish($otherWorkspaceId));
        $this->assertSame([$workspaceId], $manager->visibleWorkspaceIds());

        $this->assertTrue($ceo->canSee($workspaceId));
        $this->assertTrue($ceo->seesBotScreens());
        $this->assertFalse($ceo->canTeach($workspaceId));
        $this->assertFalse($ceo->canPublish($workspaceId));
        $this->assertFalse($ceo->canWorkTickets($workspaceId));

        $this->assertTrue($operator->canSee($workspaceId));
        $this->assertTrue($operator->canWorkTickets($workspaceId));
        $this->assertFalse($operator->canTeach($workspaceId));
        $this->assertFalse($operator->seesBotScreens());

        $this->assertTrue($admin->canPublish($otherWorkspaceId));
        $this->assertNull($admin->visibleWorkspaceIds());
    }

    private function document(string $title, string $content): KnowledgeDocument
    {
        return KnowledgeDocument::create([
            'workspace_id' => $this->bot->workspace_id, 'bot_id' => $this->bot->id, 'title' => $title, 'content' => $content,
        ]);
    }
}
