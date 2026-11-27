<?php

declare(strict_types=1);

namespace App\Channels\Data;

final readonly class IncomingSender
{
    public function __construct(
        public string $externalId,
        public ?string $username = null,
        public ?string $firstName = null,
        public ?string $lastName = null,
        public ?string $languageCode = null,
    ) {}
}
