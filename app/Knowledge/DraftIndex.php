<?php

declare(strict_types=1);

namespace App\Knowledge;

use App\Models\Bot;
use App\Releases\ReleaseManager;

/**
 * Keeps the draft passages of a bot's knowledge in step with the texts being edited,
 * so a test chat or a check searches exactly what the next release would make live.
 */
final class DraftIndex
{
    public function __construct(
        private readonly ReleaseManager $releases,
        private readonly Indexer $indexer,
    ) {}

    public function sync(Bot $bot): void
    {
        $pending = [];

        foreach ($this->releases->changes($bot)->toPublish as $document) {
            $pending[] = $document->id;

            if ($document->draft_checksum !== $this->releases->checksum((string) $document->title, (string) $document->content)) {
                $this->indexer->indexDraft($document);
            }
        }

        // Drafts that were published, undone or reverted to the live text.
        $stale = $bot->knowledgeDocuments()->whereNotNull('draft_checksum')->whereNotIn('id', $pending)->get();

        foreach ($stale as $document) {
            $this->indexer->removeDraft($document);
        }
    }
}
