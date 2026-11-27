<?php

declare(strict_types=1);

namespace App\Channels\Data;

final readonly class DownloadedFile
{
    public function __construct(
        public string $contents,
        public string $path,
        public ?int $size = null,
    ) {}
}
