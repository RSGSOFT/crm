<?php

declare(strict_types=1);

namespace App\Channels\Data;

/**
 * A person pressed a button under one of the bot's messages.
 */
final readonly class IncomingAction
{
    public function __construct(
        public int $updateId,
        public string $actionId,
        public string $chatId,
        public string $messageId,
        public IncomingSender $sender,
        public string $data,
    ) {}

    /**
     * The part of the data before the first colon: which handler the button belongs to.
     */
    public function handler(): string
    {
        return explode(':', $this->data, 2)[0];
    }

    /**
     * @return list<string> the parts after the handler name
     */
    public function arguments(): array
    {
        return array_slice(explode(':', $this->data), 1);
    }
}
