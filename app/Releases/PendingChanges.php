<?php

declare(strict_types=1);

namespace App\Releases;

use App\Models\BotPromptVersion;
use App\Models\KnowledgeDocument;

/**
 * Everything of a bot that was edited but is not live yet.
 */
final readonly class PendingChanges
{
    /**
     * @param  BotPromptVersion|null  $prompt  the draft prompt, when it differs from the live one
     * @param  list<KnowledgeDocument>  $toPublish  new documents and documents whose text or title changed
     * @param  list<KnowledgeDocument>  $toArchive  documents to take out of search
     */
    public function __construct(
        public ?BotPromptVersion $prompt,
        public array $toPublish,
        public array $toArchive,
    ) {}

    public function isEmpty(): bool
    {
        return $this->prompt === null && $this->toPublish === [] && $this->toArchive === [];
    }

    public function count(): int
    {
        return ($this->prompt === null ? 0 : 1) + count($this->toPublish) + count($this->toArchive);
    }
}
