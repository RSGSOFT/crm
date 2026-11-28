<?php

declare(strict_types=1);

namespace App\Crm;

/**
 * One ticket the model proposes for a run of messages: a subject and the messages about it.
 */
final readonly class TicketProposal
{
    /**
     * @param  list<int>  $messageIds
     */
    public function __construct(
        public string $title,
        public string $description,
        public array $messageIds,
    ) {}
}
