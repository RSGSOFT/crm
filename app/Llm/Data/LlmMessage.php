<?php

declare(strict_types=1);

namespace App\Llm\Data;

final readonly class LlmMessage
{
    /**
     * @param  string|list<array<string, mixed>>  $content  plain text or provider content blocks
     */
    public function __construct(
        public string $role,
        public string|array $content,
    ) {}

    public static function user(string|array $content): self
    {
        return new self('user', $content);
    }

    public static function assistant(string|array $content): self
    {
        return new self('assistant', $content);
    }
}
