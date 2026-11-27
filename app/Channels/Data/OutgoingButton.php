<?php

declare(strict_types=1);

namespace App\Channels\Data;

/**
 * A button under a message. Pressing it sends `data` back to the platform.
 */
final readonly class OutgoingButton
{
    /**
     * @param  string  $data  "<handler>:<payload>", at most 64 bytes (the limit of Telegram)
     */
    public function __construct(
        public string $text,
        public string $data,
    ) {}
}
