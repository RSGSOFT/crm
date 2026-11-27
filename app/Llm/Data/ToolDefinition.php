<?php

declare(strict_types=1);

namespace App\Llm\Data;

final readonly class ToolDefinition
{
    /**
     * @param  array<string, mixed>  $schema  JSON schema of the tool input
     */
    public function __construct(
        public string $name,
        public string $description,
        public array $schema,
    ) {}
}
