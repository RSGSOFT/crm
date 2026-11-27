<?php

declare(strict_types=1);

namespace App\Knowledge;

use App\Enums\KnowledgeStatus;
use App\Models\KnowledgeChunk;
use App\Models\KnowledgeDocument;
use Illuminate\Support\Facades\DB;

/**
 * Turns the text of a knowledge document into searchable chunks.
 *
 * A document can have two sets of chunks: the live ones, which the bot
 * searches for customers, and draft ones, which only the test chat and the
 * checks search while the document has unpublished edits.
 */
final class Indexer
{
    public function __construct(
        private readonly Chunker $chunker,
        private readonly TextNormalizer $normalizer,
    ) {}

    /**
     * Rebuilds every chunk of the document and marks it as searchable.
     * Draft chunks are dropped: they described a text that is no longer the draft of this live text.
     *
     * @param  string|null  $body  the text to make searchable; the document's own content when omitted
     * @param  string|null  $title  the title to search by; the document's own title when omitted
     * @return int number of chunks written
     */
    public function index(KnowledgeDocument $document, ?string $body = null, ?string $title = null): int
    {
        $content = $this->normalizer->clean($body ?? (string) $document->content);
        $title ??= (string) $document->title;
        $chunks = $this->chunker->split($content);

        DB::transaction(function () use ($document, $content, $title, $chunks): void {
            $document->chunks()->delete();
            $this->insert($document, $title, $chunks, isDraft: false);

            $document->update([
                'status' => KnowledgeStatus::Published,
                'checksum' => hash('sha256', $content),
                'draft_checksum' => null,
                'indexed_at' => now(),
            ]);
        });

        return count($chunks);
    }

    /**
     * Builds the draft chunks from the text being edited. The live chunks and the status are not touched.
     *
     * @return int number of chunks written
     */
    public function indexDraft(KnowledgeDocument $document): int
    {
        $title = (string) $document->title;
        $chunks = $this->chunker->split($this->normalizer->clean((string) $document->content));

        DB::transaction(function () use ($document, $title, $chunks): void {
            $document->chunks()->where('is_draft', true)->delete();
            $this->insert($document, $title, $chunks, isDraft: true);

            $document->update(['draft_checksum' => $this->normalizer->checksum($title, (string) $document->content)]);
        });

        return count($chunks);
    }

    public function removeDraft(KnowledgeDocument $document): void
    {
        $document->chunks()->where('is_draft', true)->delete();
        $document->update(['draft_checksum' => null]);
    }

    /**
     * Takes the document out of search. Its status is left to the caller.
     */
    public function remove(KnowledgeDocument $document): void
    {
        $document->chunks()->delete();
        $document->update(['draft_checksum' => null]);
    }

    /**
     * @param  list<string>  $chunks
     */
    private function insert(KnowledgeDocument $document, string $title, array $chunks, bool $isDraft): void
    {
        $now = now();
        $rows = [];

        foreach ($chunks as $position => $chunk) {
            $rows[] = [
                'workspace_id' => $document->workspace_id,
                'bot_id' => $document->bot_id,
                'knowledge_document_id' => $document->id,
                'position' => $position,
                'content' => $chunk,
                // The document title is searchable from every chunk of it.
                'keywords' => $this->normalizer->searchForm($title.' '.$chunk),
                'is_draft' => $isDraft,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        foreach (array_chunk($rows, 200) as $batch) {
            KnowledgeChunk::insert($batch);
        }
    }
}
