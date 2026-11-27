<?php

declare(strict_types=1);

namespace App\Knowledge;

use App\Enums\BotVariant;
use App\Enums\KnowledgeStatus;
use App\Models\Bot;
use App\Models\KnowledgeChunk;
use App\Models\KnowledgeDocument;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;

/**
 * Finds the knowledge passages that best match a question.
 *
 * MySQL / MariaDB: FULLTEXT over (content, keywords). Anywhere else, and when
 * FULLTEXT finds nothing (short words, a word in most rows), a word-by-word
 * search over the normalized keywords column.
 *
 * A bot sees only its own documents and the documents its workspace shares
 * with every bot (bot_id is null).
 */
final class Retriever
{
    private const int FALLBACK_CANDIDATES = 200;

    public function __construct(private readonly TextNormalizer $normalizer) {}

    /**
     * @return list<KnowledgeHit>
     */
    public function search(Bot $bot, string $query, ?int $limit = null, BotVariant $variant = BotVariant::Live): array
    {
        $limit = max(1, $limit ?? (int) config('bots.knowledge.search_limit'));
        $terms = $this->normalizer->terms($query);

        if ($terms === []) {
            return [];
        }

        $chunks = $this->supportsFullText() ? $this->fullText($bot, $variant, $query, $limit) : new Collection;

        if ($chunks->isEmpty()) {
            $chunks = $this->byTerms($bot, $variant, $terms, $limit);
        }

        $hits = [];

        foreach ($chunks as $chunk) {
            $hits[] = new KnowledgeHit(
                chunkId: (int) $chunk->id,
                documentId: (int) $chunk->knowledge_document_id,
                title: (string) ($chunk->document?->title ?? ''),
                content: (string) $chunk->content,
                score: (float) ($chunk->score ?? 0),
            );
        }

        return $hits;
    }

    /**
     * @return Collection<int, KnowledgeChunk>
     */
    private function fullText(Bot $bot, BotVariant $variant, string $query, int $limit): Collection
    {
        // The words as typed and in search form, so either column can match.
        $against = trim(mb_strtolower($this->normalizer->clean($query)).' '.$this->normalizer->searchForm($query));
        $match = 'MATCH(content, keywords) AGAINST (? IN NATURAL LANGUAGE MODE)';

        return $this->visibleTo($bot, $variant)
            ->select('knowledge_chunks.*')
            ->selectRaw($match.' as score', [$against])
            ->whereRaw($match, [$against])
            ->orderByDesc('score')
            ->limit($limit)
            ->get();
    }

    /**
     * @param  list<string>  $terms
     * @return Collection<int, KnowledgeChunk>
     */
    private function byTerms(Bot $bot, BotVariant $variant, array $terms, int $limit): Collection
    {
        $candidates = $this->visibleTo($bot, $variant)
            ->where(function (Builder $query) use ($terms): void {
                foreach ($terms as $term) {
                    $query->orWhere('keywords', 'like', '%'.addcslashes($term, '%_\\').'%');
                }
            })
            ->orderBy('id')
            ->limit(self::FALLBACK_CANDIDATES)
            ->get();

        foreach ($candidates as $chunk) {
            $matched = 0;

            foreach ($terms as $term) {
                if (str_contains((string) $chunk->keywords, $term)) {
                    $matched++;
                }
            }

            $chunk->score = $matched / count($terms);
        }

        return $candidates->sortByDesc('score')->take($limit)->values();
    }

    /**
     * Live: the published passages. Draft: what the next release would make live, that is the draft
     * passages of edited documents, and the published passages of documents that are neither edited
     * nor marked for removal. Shared workspace documents are always live.
     *
     * @return Builder<KnowledgeChunk>
     */
    private function visibleTo(Bot $bot, BotVariant $variant): Builder
    {
        $published = fn (): Builder => KnowledgeDocument::query()->select('id')->where('status', KnowledgeStatus::Published);

        $query = KnowledgeChunk::query()
            ->with('document:id,title')
            ->where('knowledge_chunks.workspace_id', $bot->workspace_id)
            ->where(function (Builder $query) use ($bot): void {
                $query->where('knowledge_chunks.bot_id', $bot->id)->orWhereNull('knowledge_chunks.bot_id');
            });

        if ($variant === BotVariant::Live) {
            return $query->where('is_draft', false)->whereIn('knowledge_document_id', $published());
        }

        return $query->where(function (Builder $query) use ($bot, $published): void {
            $query
                ->where(fn (Builder $draft) => $draft->where('is_draft', true)->where('knowledge_chunks.bot_id', $bot->id))
                ->orWhere(fn (Builder $live) => $live->where('is_draft', false)->whereIn(
                    'knowledge_document_id',
                    $published()->where('archive_requested', false)->whereNull('draft_checksum'),
                ));
        });
    }

    private function supportsFullText(): bool
    {
        return in_array((new KnowledgeChunk)->getConnection()->getDriverName(), ['mysql', 'mariadb'], true);
    }
}
