<?php

declare(strict_types=1);

namespace App\Speech;

final readonly class Transcript
{
    public function __construct(
        public string $text,
        public ?string $language = null,
        public ?float $seconds = null,
    ) {}
}
