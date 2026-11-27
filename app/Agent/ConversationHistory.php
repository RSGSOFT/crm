<?php

declare(strict_types=1);

namespace App\Agent;

use App\Llm\Data\LlmMessage;

final readonly class ConversationHistory
{
    /**
     * @param  list<LlmMessage>  $messages  oldest first; starts and ends with a user message
     * @param  int|null  $lastMessageId  id of the newest stored message included
     */
    public function __construct(
        public array $messages,
        public ?int $lastMessageId,
    ) {}

    public function isEmpty(): bool
    {
        return $this->messages === [];
    }
}
