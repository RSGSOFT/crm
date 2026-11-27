<?php

declare(strict_types=1);

namespace App\Releases;

use App\Enums\KnowledgeStatus;
use App\Enums\ReleaseKind;
use App\Evals\GateDecision;
use App\Evals\PublishGate;
use App\Knowledge\Indexer;
use App\Knowledge\TextNormalizer;
use App\Models\Bot;
use App\Models\BotPromptVersion;
use App\Models\BotRelease;
use App\Models\KnowledgeDocument;
use App\Models\KnowledgeDocumentRevision;
use App\Models\User;
use App\Releases\Exceptions\NothingToPublish;
use App\Releases\Exceptions\NothingToRollBack;
use App\Releases\Exceptions\PublishBlocked;
use App\Releases\Exceptions\ReleaseConflict;
use Illuminate\Support\Facades\DB;

/**
 * Moves a bot's edits to the live bot and back.
 *
 * A release covers the prompt and the bot's own knowledge documents together:
 * one publish makes both live, one rollback restores both. Nothing is ever
 * deleted; a rollback is itself a new release that points at older content.
 *
 * Documents shared by a whole workspace (bot_id is null) are outside releases.
 */
final class ReleaseManager
{
    public function __construct(
        private readonly Indexer $indexer,
        private readonly TextNormalizer $normalizer,
        private readonly PublishGate $gate,
    ) {}

    /**
     * The prompt version being edited: the existing draft, or a new copy of the live prompt.
     */
    public function draft(Bot $bot, ?User $by = null): BotPromptVersion
    {
        return DB::transaction(function () use ($bot, $by): BotPromptVersion {
            $bot = Bot::whereKey($bot->id)->lockForUpdate()->firstOrFail();
            $draft = $bot->draftPrompt();

            if ($draft !== null) {
                return $draft;
            }

            $live = $bot->publishedPrompt();

            return $bot->promptVersions()->create([
                'workspace_id' => $bot->workspace_id,
                'version' => ((int) $bot->promptVersions()->max('version')) + 1,
                'system_prompt' => (string) $live?->system_prompt,
                'examples' => $live?->examples,
                'created_by' => $by?->id,
                'based_on_version_id' => $live?->id,
            ]);
        });
    }

    /**
     * Whether the test questions allow the pending changes to go live.
     */
    public function gate(Bot $bot): GateDecision
    {
        return $this->gate->check($bot);
    }

    public function changes(Bot $bot): PendingChanges
    {
        $draft = $bot->draftPrompt();
        $live = $bot->publishedPrompt();

        if ($draft !== null && ($this->samePrompt($draft, $live) || trim((string) $draft->system_prompt) === '')) {
            $draft = null;
        }

        $toPublish = [];
        $toArchive = [];

        foreach ($bot->knowledgeDocuments()->where('status', '!=', KnowledgeStatus::Archived)->orderBy('id')->get() as $document) {
            if ($document->archive_requested) {
                $toArchive[] = $document;
            } elseif ($this->needsPublishing($document)) {
                $toPublish[] = $document;
            }
        }

        return new PendingChanges($draft, $toPublish, $toArchive);
    }

    /**
     * Makes every pending change live as one release.
     *
     * A bot with test questions goes live only on a clean check of exactly this draft (see PublishGate).
     *
     * @param  int|null  $expectedReleaseId  the release the person saw as live (0 when there was none); null skips the check
     * @param  string|null  $overrideReason  a written reason to publish although the test questions block it; it is recorded
     *
     * @throws NothingToPublish
     * @throws ReleaseConflict
     * @throws PublishBlocked
     */
    public function publish(Bot $bot, ?User $by = null, ?string $note = null, ?int $expectedReleaseId = null, ?string $overrideReason = null): BotRelease
    {
        return DB::transaction(function () use ($bot, $by, $note, $expectedReleaseId, $overrideReason): BotRelease {
            $bot = Bot::whereKey($bot->id)->lockForUpdate()->firstOrFail();
            $this->assertStillCurrent($bot, $expectedReleaseId);

            $changes = $this->changes($bot);

            if ($changes->isEmpty()) {
                throw new NothingToPublish('There is nothing new to publish.');
            }

            $decision = $this->gate->check($bot);
            $overrideReason = trim((string) $overrideReason);

            if (! $decision->allowed && $overrideReason === '') {
                throw new PublishBlocked($decision);
            }

            if ($changes->prompt !== null) {
                $changes->prompt->forceFill(['published_at' => now()])->save();
                $bot->published_prompt_version_id = $changes->prompt->id;
            }

            foreach ($changes->toArchive as $document) {
                $this->indexer->remove($document);
                $document->update([
                    'status' => KnowledgeStatus::Archived,
                    'published_revision_id' => null,
                    'archive_requested' => false,
                ]);
            }

            foreach ($changes->toPublish as $document) {
                $this->publishDocument($document, $by);
            }

            return $this->record($bot, ReleaseKind::Publish, $by, $note, decision: $decision, overrideReason: $overrideReason);
        });
    }

    /**
     * Restores the prompt and the knowledge of an earlier release (by default the one before the live one).
     * Drafts are left as they are, so the edits that were undone can be corrected and published again.
     *
     * @throws NothingToRollBack
     * @throws ReleaseConflict
     */
    public function rollback(Bot $bot, ?BotRelease $to = null, ?User $by = null, ?string $note = null, ?int $expectedReleaseId = null): BotRelease
    {
        return DB::transaction(function () use ($bot, $to, $by, $note, $expectedReleaseId): BotRelease {
            $bot = Bot::whereKey($bot->id)->lockForUpdate()->firstOrFail();
            $this->assertStillCurrent($bot, $expectedReleaseId);

            $to ??= $bot->releases()->where('id', '<', (int) $bot->current_release_id)->orderByDesc('id')->first();

            if ($to === null || $to->bot_id !== $bot->id || $to->id === $bot->current_release_id) {
                throw new NothingToRollBack('There is no earlier release to return to.');
            }

            if ($to->prompt_version_id !== null && BotPromptVersion::whereKey($to->prompt_version_id)->exists()) {
                $bot->published_prompt_version_id = $to->prompt_version_id;
            }

            $wanted = $to->knowledge ?? [];

            foreach ($bot->knowledgeDocuments()->orderBy('id')->get() as $document) {
                $revisionId = $wanted[$document->id] ?? null;

                if ($revisionId === null) {
                    if ($document->status === KnowledgeStatus::Published) {
                        // Not live at that release: back to an unpublished draft.
                        $this->indexer->remove($document);
                        $document->update(['status' => KnowledgeStatus::Draft, 'published_revision_id' => null]);
                    }

                    continue;
                }

                if ($document->status === KnowledgeStatus::Published && (int) $document->published_revision_id === (int) $revisionId) {
                    continue;
                }

                $revision = $document->revisions()->whereKey($revisionId)->first();

                if ($revision !== null) {
                    $this->makeLive($document, $revision);
                }
            }

            return $this->record($bot, ReleaseKind::Rollback, $by, $note, $to);
        });
    }

    /**
     * Checksum of a document as it would be published: title and cleaned text.
     */
    public function checksum(string $title, string $content): string
    {
        return $this->normalizer->checksum($title, $content);
    }

    private function publishDocument(KnowledgeDocument $document, ?User $by): void
    {
        $body = $this->normalizer->clean((string) $document->content);

        $revision = KnowledgeDocumentRevision::create([
            'workspace_id' => $document->workspace_id,
            'bot_id' => $document->bot_id,
            'knowledge_document_id' => $document->id,
            'revision' => ((int) $document->revisions()->max('revision')) + 1,
            'title' => (string) $document->title,
            'body' => $body,
            'checksum' => $this->checksum((string) $document->title, $body),
            'created_by' => $by?->id,
            'created_at' => now(),
        ]);

        $this->makeLive($document, $revision);
    }

    private function makeLive(KnowledgeDocument $document, KnowledgeDocumentRevision $revision): void
    {
        $this->indexer->index($document, $revision->body, $revision->title);

        $document->update([
            'status' => KnowledgeStatus::Published,
            'published_revision_id' => $revision->id,
            'archive_requested' => false,
        ]);
    }

    private function needsPublishing(KnowledgeDocument $document): bool
    {
        if (trim((string) $document->content) === '') {
            return false;
        }

        if ($document->status !== KnowledgeStatus::Published || $document->published_revision_id === null) {
            return true;
        }

        return $document->publishedRevision?->checksum !== $this->checksum((string) $document->title, (string) $document->content);
    }

    private function samePrompt(BotPromptVersion $draft, ?BotPromptVersion $live): bool
    {
        return $live !== null
            && trim((string) $draft->system_prompt) === trim((string) $live->system_prompt)
            && ($draft->examples ?? []) == ($live->examples ?? []);
    }

    private function assertStillCurrent(Bot $bot, ?int $expectedReleaseId): void
    {
        if ($expectedReleaseId !== null && (int) $bot->current_release_id !== $expectedReleaseId) {
            throw new ReleaseConflict('Someone else has published in the meantime. Reload the page and check the changes again.');
        }
    }

    private function record(
        Bot $bot,
        ReleaseKind $kind,
        ?User $by,
        ?string $note,
        ?BotRelease $restored = null,
        ?GateDecision $decision = null,
        string $overrideReason = '',
    ): BotRelease {
        $release = BotRelease::create([
            'workspace_id' => $bot->workspace_id,
            'bot_id' => $bot->id,
            'number' => ((int) $bot->releases()->max('number')) + 1,
            'kind' => $kind,
            'prompt_version_id' => $bot->published_prompt_version_id,
            'knowledge' => $bot->knowledgeDocuments()
                ->where('status', KnowledgeStatus::Published)
                ->pluck('published_revision_id', 'id')
                ->all(),
            'restored_release_id' => $restored?->id,
            'published_by' => $by?->id,
            'note' => filled($note) ? trim((string) $note) : null,
            'eval_run_id' => $decision?->run?->id,
            'gate_override' => $decision !== null && ! $decision->allowed ? $overrideReason : null,
            'created_at' => now(),
        ]);

        $bot->current_release_id = $release->id;
        $bot->save();

        return $release;
    }
}
