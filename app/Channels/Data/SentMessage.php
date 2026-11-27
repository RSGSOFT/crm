<?php

declare(strict_types=1);

namespace App\Channels\Data;

final readonly class SentMessage
{
    /**
     * @param  string|null  $fileId  the channel's id of the file that was sent, to reuse next time
     */
    public function __construct(
        public string $externalMessageId,
        public ?string $fileId = null,
    ) {}
}
