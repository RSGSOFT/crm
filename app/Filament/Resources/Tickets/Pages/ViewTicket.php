<?php

declare(strict_types=1);

namespace App\Filament\Resources\Tickets\Pages;

use App\Filament\Resources\Tickets\TicketResource;
use App\Models\ConversationCase;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;

class ViewTicket extends ViewRecord
{
    protected static string $resource = TicketResource::class;

    public function getTitle(): string|Htmlable
    {
        /** @var ConversationCase $ticket */
        $ticket = $this->getRecord();

        return __('Ticket #:id', ['id' => $ticket->id]).(filled($ticket->topic) ? ': '.$ticket->topic : '');
    }

    protected function getHeaderActions(): array
    {
        return [
            TicketResource::assignAction(),
            TicketResource::closeAction(),
        ];
    }
}
