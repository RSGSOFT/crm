<?php

declare(strict_types=1);

namespace App\Knowledge;

final readonly class KnowledgeHit
{
    public function __construct(
        public int $chunkId,
        public int $documentId,
        public string $title,
        public string $content,
        public float $score,
    ) {}
}
