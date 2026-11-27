<?php

declare(strict_types=1);

namespace App\Channels\Data;

final readonly class OutgoingMessage
{
    /**
     * @param  OutgoingFile|null  $file  when set, the file is sent and the text becomes its caption
     * @param  list<OutgoingButton>  $buttons  shown in one row under the message
     */
    public function __construct(
        public string $chatId,
        public string $text,
        public ?string $replyToMessageId = null,
        public ?OutgoingFile $file = null,
        public array $buttons = [],
    ) {}
}
