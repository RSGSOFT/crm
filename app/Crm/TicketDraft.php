<?php

declare(strict_types=1);

namespace App\Crm;

/**
 * What the model proposes for a new ticket.
 */
final readonly class TicketDraft
{
    public function __construct(
        public string $title,
        public string $description,
    ) {}
}
