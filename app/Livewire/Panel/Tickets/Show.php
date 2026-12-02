<?php

declare(strict_types=1);

namespace App\Livewire\Panel\Tickets;

use App\Crm\TicketPresenter;
use App\Crm\TicketTracker;
use App\Enums\CaseStatus;
use App\Enums\KnowledgeKind;
use App\Models\ConversationCase;
use App\Models\KnowledgeDocument;
use App\Models\Message;
use App\Panel\WorkspaceScope;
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

    /** Another open ticket to join into this one. */
    public string $mergeWith = '';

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

        abort_unless($contactId === null || array_key_exists($contactId, TicketPresenter::assigneeOptions($ticket->workspace_id)), 403);

        $ticket->update(['assigned_contact_id' => $contactId]);
        $this->notice = __('Saved');
    }

    /**
     * Joins another open ticket of the same chat into this one.
     */
    public function merge(TicketTracker $tickets): void
    {
        $ticket = $this->ticket();

        abort_unless(WorkspaceScope::canWorkTickets($ticket->workspace_id), 403);

        $other = ctype_digit($this->mergeWith) ? WorkspaceScope::apply(ConversationCase::query())->find((int) $this->mergeWith) : null;

        abort_unless($other !== null && $tickets->canMerge($ticket, $other), 403);

        $tickets->merge($ticket, $other);
        $this->mergeWith = '';
        $this->notice = __('Ticket #:id is joined into this one.', ['id' => $other->id]);
    }

    /**
     * Turns the AI's knowledge draft of this ticket into a draft knowledge document of the kind "solution".
     * The bot uses it only after an admin presses "Make live" on the Teach page.
     */
    public function addToKnowledge(): void
    {
        $ticket = $this->ticket();
        $report = $ticket->report;

        abort_unless(WorkspaceScope::canTeach($ticket->workspace_id), 403);
        abort_if($report === null || blank($report->knowledge_draft) || $report->knowledge_document_id !== null || $ticket->bot_id === null, 403);

        $document = KnowledgeDocument::create([
            'workspace_id' => $ticket->workspace_id,
            'bot_id' => $ticket->bot_id,
            'kind' => KnowledgeKind::Solution,
            'title' => mb_substr((string) ($ticket->topic ?? __('Ticket #:id', ['id' => $ticket->id])), 0, 255),
            'content' => $report->knowledge_draft,
            'source_type' => 'text',
            'created_by' => WorkspaceScope::user()?->id,
        ]);

        $report->update(['knowledge_document_id' => $document->id]);
        $this->notice = __('Saved as a draft. The bot uses it after "Make live" on its Teach page.');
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
            'report' => TicketPresenter::seesAiReport($ticket->workspace_id) ? $ticket->report : null,
            'seesReport' => TicketPresenter::seesAiReport($ticket->workspace_id),
            'canTeach' => WorkspaceScope::canTeach($ticket->workspace_id),
            'employees' => TicketPresenter::assigneeOptions($ticket->workspace_id),
            'mergeable' => $this->mergeable($ticket),
            'timezone' => (string) config('bots.timezone'),
        ])->title(__('Ticket #:id', ['id' => $ticket->id]));
    }

    /**
     * Other open tickets of the same chat, which this one may absorb.
     *
     * @return array<int, string>
     */
    private function mergeable(ConversationCase $ticket): array
    {
        if (! $ticket->isOpen()) {
            return [];
        }

        return WorkspaceScope::apply(ConversationCase::query())
            ->where('workspace_id', $ticket->workspace_id)
            ->where('status', CaseStatus::Open)
            ->whereKeyNot($ticket->id)
            ->where('conversation_id', $ticket->conversation_id)
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->mapWithKeys(fn (ConversationCase $other): array => [
                $other->id => '#'.$other->id.' · '.($other->topic ?? '—'),
            ])
            ->all();
    }

    /**
     * A ticket of another workspace does not exist for this person.
     */
    private function ticket(): ConversationCase
    {
        return WorkspaceScope::apply(ConversationCase::query())
            ->with(['conversation.contact', 'conversation.tags', 'company', 'location', 'assignee', 'openedBy', 'closedBy', 'report.staffContact', 'category'])
            ->findOrFail($this->ticketId);
    }
}
