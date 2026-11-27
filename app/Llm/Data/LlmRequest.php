<?php

declare(strict_types=1);

namespace App\Llm\Data;

final readonly class LlmRequest
{
    /**
     * @param  list<SystemBlock>  $system
     * @param  list<LlmMessage>  $messages
     * @param  list<ToolDefinition>  $tools
     */
    public function __construct(
        public string $model,
        public array $system,
        public array $messages,
        public array $tools = [],
        public ?int $maxTokens = null,
        public ?int $timeoutSeconds = null,
    ) {}

    /**
     * @param  list<LlmMessage>  $messages
     */
    public function withMessages(array $messages, ?int $timeoutSeconds = null): self
    {
        return new self($this->model, $this->system, $messages, $this->tools, $this->maxTokens, $timeoutSeconds ?? $this->timeoutSeconds);
    }
}
