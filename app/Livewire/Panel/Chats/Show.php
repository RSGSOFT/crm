<?php

declare(strict_types=1);

namespace App\Livewire\Panel\Chats;

use App\Crm\Exceptions\TicketDraftFailed;
use App\Crm\Exceptions\TicketNeedsClientMessage;
use App\Crm\TicketAnnouncer;
use App\Crm\TicketDrafter;
use App\Crm\TicketProposal;
use App\Crm\TicketTracker;
use App\Enums\CaseStatus;
use App\Enums\ConversationSource;
use App\Enums\MessageRole;
use App\Llm\Exceptions\LlmException;
use App\Models\Conversation;
use App\Models\ConversationCase;
use App\Models\Message;
use App\Panel\WorkspaceScope;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One conversation: everything written in a chat, newest at the bottom, with
 * the Telegram id of every sender and the ticket each message belongs to.
 *
 * In a client chat an admin or an operator starts tickets by hand. "Start ticket"
 * on a message sends it and the messages after it to the model, which proposes
 * one or several tickets; the person accepts them one by one or ticks several
 * to merge them. "Create ticket" is the same by hand: tick messages, write a title.
 */
#[Layout('layouts.panel')]
class Show extends Component
{
    private const int STEP = 200;

    #[Locked]
    public int $chatId;

    public int $limit = self::STEP;

    /** The form for a new ticket is open. */
    public bool $ticketForm = false;

    /** @var list<string> ids of the messages ticked for the new ticket */
    public array $picked = [];

    public string $ticketTitle = '';

    public string $ticketDescription = '';

    /**
     * Tickets the model proposed and the person has not decided on yet.
     *
     * @var list<array{title: string, description: string, messages: list<int>}>
     */
    public array $proposals = [];

    /** @var list<string> positions of the ticked proposals; more than one means "merge" */
    public array $checked = [];

    /** The message "Start ticket" was pressed on. */
    #[Locked]
    public ?int $proposalFrom = null;

    /** @var array{kind: string, text: string}|null */
    public ?array $notice = null;

    public function mount(int $chat): void
    {
        $this->chatId = $chat;
        $this->chat();
    }

    public function older(): void
    {
        $this->limit += self::STEP;
    }

    /**
     * "Start ticket" on a message: the model reads it and the messages after it and proposes tickets.
     */
    public function startTicket(int $messageId, TicketDrafter $drafter): void
    {
        $chat = $this->ticketChat();

        $from = $this->pickable($chat)->with('contact')->findOrFail($messageId);

        // Our own words never start a ticket, and what is before the last sorted message is already sorted.
        abort_if($this->isOurs($from) || $from->id < (int) $chat->tickets_from_message_id, 403);

        $messages = $this->pickable($chat)
            ->where('id', '>=', $from->id)
            ->with('contact')
            ->orderBy('id')
            ->limit(1 + (int) config('bots.cases.draft_max_messages'))
            ->get();

        $this->cancelTicket();
        $this->cancelProposals();

        try {
            $proposals = $drafter->propose($messages);
        } catch (LlmException|TicketDraftFailed $exception) {
            report($exception);

            // Without the model the person does the same by hand.
            $this->picked = $messages->pluck('id')->map(fn (int $id): string => (string) $id)->all();
            $this->openForm();
            $this->say('danger', __('Claude did not answer. Write the title and the description by hand, or try again.'));

            return;
        }

        if ($proposals === []) {
            $this->say('info', __('Claude found no problem or request in these messages. To make a ticket anyway, use "Create ticket".'));

            return;
        }

        $this->proposalFrom = $from->id;
        $this->proposals = array_map(fn (TicketProposal $proposal): array => [
            'title' => $proposal->title,
            'description' => $proposal->description,
            'messages' => $proposal->messageIds,
        ], $proposals);
        $this->notice = null;
    }

    /**
     * One ticked proposal becomes a ticket; several ticked ones become one merged ticket.
     */
    public function acceptProposals(TicketTracker $tickets): void
    {
        $chat = $this->ticketChat();
        $chosen = $this->chosenProposals();

        if ($chosen === []) {
            $this->say('danger', __('Tick at least one proposal first.'));

            return;
        }

        $title = trim((string) preg_replace('/\s+/u', ' ', (string) $chosen[0]['title']));

        if ($title === '' || mb_strlen($title) > TicketTracker::TITLE_LENGTH) {
            $this->say('danger', __('A ticket needs a short title.'));

            return;
        }

        $description = implode("\n\n", array_unique(array_filter(array_map(fn (array $proposal): string => trim((string) $proposal['description']), $chosen))));
        $ids = array_merge(...array_map(fn (array $proposal): array => array_filter((array) $proposal['messages'], 'is_int'), $chosen));

        try {
            $ticket = $tickets->openFrom(
                $chat,
                $ids === [] ? new Collection : $this->pickable($chat)->whereIn('id', array_slice($ids, 0, 200))->with('contact')->orderBy('id')->get(),
                $title,
                mb_substr($description, 0, TicketTracker::DESCRIPTION_LENGTH),
            );
        } catch (TicketNeedsClientMessage) {
            $this->say('danger', __('This proposal has no message of the client any more. Mark it "Not a ticket".'));

            return;
        }

        $this->dropChosen($chat, $this->createdNotice($ticket));
    }

    /**
     * The ticked proposals are not tickets: they are taken off the list and nothing is created.
     */
    public function dismissProposals(): void
    {
        $chat = $this->ticketChat();

        if ($this->chosenProposals() === []) {
            $this->say('danger', __('Tick at least one proposal first.'));

            return;
        }

        $this->dropChosen($chat, __('Removed from the list.'));
    }

    public function cancelProposals(): void
    {
        $this->proposals = [];
        $this->checked = [];
        $this->proposalFrom = null;
    }

    /**
     * "Create ticket": an empty form; the person ticks the messages.
     */
    public function createTicket(): void
    {
        $this->ticketChat();
        $this->picked = [];
        $this->openForm();
    }

    public function fillWithClaude(TicketDrafter $drafter): void
    {
        $messages = $this->pickedMessages($this->ticketChat());

        if (! $messages->contains(fn (Message $message): bool => ! $this->isOurs($message))) {
            $this->say('danger', __('Tick at least one message of the client first.'));

            return;
        }

        try {
            $draft = $drafter->draft($messages);
        } catch (LlmException|TicketDraftFailed $exception) {
            report($exception);
            $this->say('danger', __('Claude did not answer. Write the title and the description by hand, or try again.'));

            return;
        }

        $this->ticketTitle = $draft->title;
        $this->ticketDescription = $draft->description;
        $this->say('success', __('Claude filled in the title and the description. Check them and press "Create ticket".'));
    }

    public function saveTicket(TicketTracker $tickets): void
    {
        $chat = $this->ticketChat();

        $this->ticketTitle = trim((string) preg_replace('/\s+/u', ' ', $this->ticketTitle));
        $this->ticketDescription = trim($this->ticketDescription);

        $this->validate([
            'ticketTitle' => ['required', 'string', 'max:'.TicketTracker::TITLE_LENGTH],
            'ticketDescription' => ['nullable', 'string', 'max:'.TicketTracker::DESCRIPTION_LENGTH],
        ], [
            'ticketTitle.required' => __('A ticket needs a short title.'),
            'ticketTitle.max' => __('The title is too long.'),
            'ticketDescription.max' => __('The description is too long.'),
        ]);

        try {
            $ticket = $tickets->openFrom($chat, $this->pickedMessages($chat), $this->ticketTitle, $this->ticketDescription);
        } catch (TicketNeedsClientMessage) {
            $this->say('danger', __('Tick at least one message of the client first.'));

            return;
        }

        $this->cancelTicket();
        $this->say('success', $this->createdNotice($ticket));
    }

    public function cancelTicket(): void
    {
        $this->ticketForm = false;
        $this->picked = [];
        $this->ticketTitle = '';
        $this->ticketDescription = '';
        $this->resetErrorBag();
    }

    public function render(): View
    {
        $chat = $this->chat();
        $total = $chat->messages()->count();

        return view('livewire.panel.chats.show', [
            'chat' => $chat,
            'messages' => $chat->messages()->with(['contact', 'case:id,uuid,status'])->orderByDesc('id')->limit($this->limit)->get()->reverse()->values(),
            'hasOlder' => $total > $this->limit,
            'total' => $total,
            'timezone' => (string) config('bots.timezone'),
            'canTicket' => $chat->isClientChat() && WorkspaceScope::canWorkTickets($chat->workspace_id),
            'sortedFrom' => (int) $chat->tickets_from_message_id,
        ])->title(__('Conversation'));
    }

    /**
     * @return list<array{title: string, description: string, messages: list<int>}>
     */
    private function chosenProposals(): array
    {
        $chosen = [];

        foreach ($this->proposals as $position => $proposal) {
            if (in_array((string) $position, array_map('strval', $this->checked), true) && is_array($proposal)) {
                $chosen[] = $proposal + ['title' => '', 'description' => '', 'messages' => []];
            }
        }

        return $chosen;
    }

    /**
     * Takes the decided proposals off the list and remembers how far the chat is sorted.
     */
    private function dropChosen(Conversation $chat, string $done): void
    {
        if ($this->proposalFrom !== null && $this->proposalFrom > (int) $chat->tickets_from_message_id) {
            $chat->update(['tickets_from_message_id' => $this->proposalFrom]);
        }

        $ticked = array_map('strval', $this->checked);
        $this->proposals = array_values(array_filter($this->proposals, fn (int $position): bool => ! in_array((string) $position, $ticked, true), ARRAY_FILTER_USE_KEY));
        $this->checked = [];

        if ($this->proposals === []) {
            $this->cancelProposals();
            $this->say('success', $done.' '.__('Every proposal is decided.'));

            return;
        }

        $this->say('success', $done);
    }

    /**
     * Tells the chat about the new ticket and says in the panel whether that worked.
     */
    private function createdNotice(ConversationCase $ticket): string
    {
        $told = app(TicketAnnouncer::class)->created($ticket);

        return __('Ticket #:id is created.', ['id' => $ticket->id]).' '
            .($told ? __('The chat was told its number and title.') : __('The chat could not be told: Telegram did not accept the message.'));
    }

    private function openForm(): void
    {
        $this->ticketForm = true;
        $this->ticketTitle = '';
        $this->ticketDescription = '';
        $this->notice = null;
        $this->resetErrorBag();
    }

    private function say(string $kind, string $text): void
    {
        $this->notice = ['kind' => $kind, 'text' => $text];
    }

    private function isOurs(Message $message): bool
    {
        return $message->role === MessageRole::Assistant || (bool) $message->contact?->isStaff();
    }

    /**
     * Messages of the chat that may go into a new ticket: everything except what a closed ticket already holds.
     *
     * @return Builder<Message>
     */
    private function pickable(Conversation $chat): Builder
    {
        return Message::query()
            ->where('conversation_id', $chat->id)
            ->where(fn (Builder $query) => $query
                ->whereNull('case_id')
                ->orWhereHas('case', fn (Builder $ticket) => $ticket->where('status', CaseStatus::Open)));
    }

    /**
     * The ticked messages, checked against the chat: an id from another chat is simply not there.
     *
     * @return Collection<int, Message>
     */
    private function pickedMessages(Conversation $chat): Collection
    {
        $ids = array_map('intval', array_filter($this->picked, fn (mixed $id): bool => is_string($id) && ctype_digit($id)));

        if ($ids === []) {
            return new Collection;
        }

        return $this->pickable($chat)->whereIn('id', array_slice($ids, 0, 200))->with('contact')->orderBy('id')->get();
    }

    /**
     * The chat, for a person who may work with tickets. Our own chats give no tickets.
     */
    private function ticketChat(): Conversation
    {
        $chat = $this->chat();

        abort_unless(WorkspaceScope::canWorkTickets($chat->workspace_id) && $chat->isClientChat(), 403);

        return $chat;
    }

    /**
     * A real chat of a workspace the person belongs to; anything else does not exist for them.
     */
    private function chat(): Conversation
    {
        return WorkspaceScope::apply(Conversation::query())
            ->where('source', ConversationSource::Live)
            ->with(['contact', 'company', 'location', 'tags', 'bot'])
            ->findOrFail($this->chatId);
    }
}
