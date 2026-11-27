<?php

declare(strict_types=1);

namespace App\Llm\Data;

final readonly class SystemBlock
{
    /**
     * @param  bool  $cacheBreakpoint  everything up to and including this block is stable and may be cached
     */
    public function __construct(
        public string $text,
        public bool $cacheBreakpoint = false,
    ) {}
}
