<?php

declare(strict_types=1);

namespace App\Channels\Data;

use App\Enums\ChatType;

final readonly class IncomingMessage
{
    /**
     * @param  string  $text  message text or photo caption; may be empty when there are attachments
     * @param  bool  $addressedToBot  private chat, or a group message the bot should answer
     * @param  list<IncomingAttachment>  $attachments
     * @param  string|null  $replyToMessageId  the channel's id of the message this one answers
     */
    public function __construct(
        public int $updateId,
        public string $chatId,
        public ChatType $chatType,
        public ?string $chatTitle,
        public string $messageId,
        public string $text,
        public IncomingSender $sender,
        public bool $addressedToBot,
        public array $attachments = [],
        public ?string $replyToMessageId = null,
    ) {}
}
