<?php

declare(strict_types=1);

namespace App\Panel;

use App\Enums\KnowledgeStatus;
use App\Models\KnowledgeDocument;
use App\Releases\ReleaseManager;
use Illuminate\Database\Eloquent\Builder;

/**
 * A knowledge document in the words the panel shows, and which documents the panel shows at all.
 */
final class KnowledgePresenter
{
    /**
     * Documents of the bots in the person's workspaces. Documents shared by a
     * whole workspace (no bot) are outside releases and are not listed.
     *
     * @return Builder<KnowledgeDocument>
     */
    public static function query(): Builder
    {
        return WorkspaceScope::apply(KnowledgeDocument::query())->whereNotNull('bot_id');
    }

    /**
     * Where the document stands: live, live with unpublished edits, a draft, or on its way out of search.
     */
    public static function state(KnowledgeDocument $document): string
    {
        if ($document->status === KnowledgeStatus::Archived) {
            return __('Removed');
        }

        if ($document->archive_requested) {
            return __('Will be removed');
        }

        if ($document->status === KnowledgeStatus::Draft) {
            return __('Draft');
        }

        return self::isEdited($document) ? __('Live, edited') : __('Live');
    }

    /**
     * The colour of the state label.
     */
    public static function stateColor(KnowledgeDocument $document): string
    {
        return match (true) {
            $document->status === KnowledgeStatus::Archived, $document->archive_requested => 'danger',
            $document->status === KnowledgeStatus::Draft => 'neutral',
            self::isEdited($document) => 'warning',
            default => 'success',
        };
    }

    /**
     * Only a document that was never live can be deleted; a published one is taken out of search instead.
     */
    public static function canDelete(KnowledgeDocument $document): bool
    {
        return WorkspaceScope::canTeach($document->workspace_id)
            && $document->status === KnowledgeStatus::Draft
            && ! $document->revisions()->exists();
    }

    /**
     * The text being edited differs from the text the bot searches.
     */
    private static function isEdited(KnowledgeDocument $document): bool
    {
        return $document->publishedRevision?->checksum
            !== app(ReleaseManager::class)->checksum((string) $document->title, (string) $document->content);
    }
}
