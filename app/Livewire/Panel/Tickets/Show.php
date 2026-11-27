<?php

declare(strict_types=1);

namespace App\Livewire\Panel\Tickets;

use App\Crm\TicketPresenter;
use App\Crm\TicketTracker;
use App\Filament\Support\WorkspaceScope;
use App\Models\ConversationCase;
use App\Models\Message;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One ticket: who, where, when, and the messages with the Telegram ids of the
 * chat and of every sender.
 */
#[Layout('layouts.panel')]
class Show extends Component
{
    private const int MESSAGES = 300;

    #[Locked]
    public int $ticketId;

    /** Show every message of the chat, not only those of this ticket. */
    public bool $wholeChat = false;

    public string $assignee = '';

    public ?string $notice = null;

    public function mount(string $ticket): void
    {
        // The address carries the uuid; a ticket of another workspace does not exist for this person.
        $this->ticketId = (int) WorkspaceScope::apply(ConversationCase::query())->where('uuid', $ticket)->firstOrFail()->id;
        $this->assignee = (string) ($this->ticket()->assigned_contact_id ?? '');
    }

    public function assign(): void
    {
        $ticket = $this->ticket();

        abort_unless($ticket->isOpen() && WorkspaceScope::canWorkTickets($ticket->workspace_id), 403);

        $contactId = ctype_digit($this->assignee) ? (int) $this->assignee : null;

        abort_unless($contactId === null || array_key_exists($contactId, TicketPresenter::staffOptions($ticket->workspace_id)), 403);

        $ticket->update(['assigned_contact_id' => $contactId]);
        $this->notice = __('Saved');
    }

    public function close(): void
    {
        $ticket = $this->ticket();

        abort_unless(WorkspaceScope::canWorkTickets($ticket->workspace_id), 403);

        app(TicketTracker::class)->close($ticket, WorkspaceScope::user());
        $this->notice = __('The ticket is closed.');
    }

    public function render(): View
    {
        $ticket = $this->ticket();

        $messages = ($this->wholeChat
            ? Message::where('conversation_id', $ticket->conversation_id)
            : $ticket->messages())
            ->with('contact')
            ->orderByDesc('id')
            ->limit(self::MESSAGES)
            ->get()
            ->reverse()
            ->values();

        return view('livewire.panel.tickets.show', [
            'ticket' => $ticket,
            'messages' => $messages,
            'canWork' => WorkspaceScope::canWorkTickets($ticket->workspace_id),
            'employees' => TicketPresenter::staffOptions($ticket->workspace_id),
            'timezone' => (string) config('bots.timezone'),
        ])->title(__('Ticket #:id', ['id' => $ticket->id]));
    }

    /**
     * A ticket of another workspace does not exist for this person.
     */
    private function ticket(): ConversationCase
    {
        return WorkspaceScope::apply(ConversationCase::query())
            ->with(['conversation.contact', 'conversation.tags', 'company', 'location', 'assignee', 'openedBy', 'closedBy'])
            ->findOrFail($this->ticketId);
    }
}
