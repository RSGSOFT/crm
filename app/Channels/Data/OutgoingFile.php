<?php

declare(strict_types=1);

namespace App\Channels\Data;

final readonly class OutgoingFile
{
    /**
     * @param  string  $id  the channel's own id of a file it already has; files are never uploaded from this server
     */
    public function __construct(
        public string $id,
    ) {}
}
