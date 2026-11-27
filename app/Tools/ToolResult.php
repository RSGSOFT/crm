<?php

declare(strict_types=1);

namespace App\Tools;

final readonly class ToolResult
{
    /**
     * @param  string  $content  what the model reads
     * @param  array<string, mixed>  $meta  structured facts kept in tool_calls.meta, never sent to the model
     */
    public function __construct(
        public string $content,
        public bool $isError = false,
        public array $meta = [],
    ) {}

    /**
     * @param  array<string, mixed>  $meta
     */
    public static function ok(string $content, array $meta = []): self
    {
        return new self($content, false, $meta);
    }

    public static function error(string $content): self
    {
        return new self($content, true);
    }
}
