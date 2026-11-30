<?php

declare(strict_types=1);

namespace App\Livewire\Panel\Contacts;

use App\Crm\TicketPresenter;
use App\Enums\ContactKind;
use App\Enums\ConversationSource;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Panel\WorkspaceScope;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Everyone who has written to the bot or in its groups. An admin marks a person
 * as our employee or as a client's employee. A person is not tied to one client:
 * the same person can write in the groups of several clients and to the bot directly.
 */
#[Layout('layouts.panel')]
class Index extends Component
{
    use WithPagination;

    /** How many chat names a row shows before "+N". */
    private const int CHATS_SHOWN = 3;

    #[Url]
    public string $search = '';

    #[Url]
    public string $kind = '';

    /** The person whose kind is being set. */
    public ?int $editing = null;

    public string $editKind = '';

    public ?string $notice = null;

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'kind'], true)) {
            $this->resetPage();
        }
    }

    public function edit(int $contactId): void
    {
        $contact = $this->contact($contactId);

        $this->editing = $contact->id;
        $this->editKind = $contact->kind->value;
    }

    public function cancel(): void
    {
        $this->editing = null;
    }

    public function save(): void
    {
        $contact = $this->contact((int) $this->editing);
        $kind = ContactKind::tryFrom($this->editKind);

        abort_if($kind === null, 422);

        $contact->update(['kind' => $kind]);

        $this->editing = null;
        $this->notice = __('Saved');
    }

    public function render(): View
    {
        $search = '%'.addcslashes(trim($this->search), '%_\\').'%';

        $contacts = WorkspaceScope::apply(Contact::query())
            ->when(ContactKind::tryFrom($this->kind) !== null, fn (Builder $query) => $query->where('kind', $this->kind))
            ->when(trim($this->search) !== '', fn (Builder $query) => $query->where(fn (Builder $name) => $name
                ->where('first_name', 'like', $search)
                ->orWhere('last_name', 'like', $search)
                ->orWhere('username', 'like', $search)))
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate(25);

        return view('livewire.panel.contacts.index', [
            'contacts' => $contacts,
            'chats' => $this->chatsOf($contacts->getCollection()->modelKeys()),
            'chatsShown' => self::CHATS_SHOWN,
            'kinds' => collect(ContactKind::cases())->mapWithKeys(fn (ContactKind $kind): array => [$kind->value => $kind->label()])->all(),
        ])->title(__('Contacts'));
    }

    /**
     * The real chats each person has written in: contact id => chat names, the most recent chat first.
     *
     * @param  array<int, int>  $contactIds
     * @return array<int, list<string>>
     */
    private function chatsOf(array $contactIds): array
    {
        if ($contactIds === []) {
            return [];
        }

        $pairs = Message::query()
            ->whereIn('contact_id', $contactIds)
            ->select('contact_id', 'conversation_id')
            ->distinct()
            ->toBase()
            ->get();

        /** @var Collection<int, Conversation> $conversations */
        $conversations = WorkspaceScope::apply(Conversation::query())
            ->whereIn('id', $pairs->pluck('conversation_id')->unique()->all())
            ->where('source', ConversationSource::Live)
            ->with('contact')
            ->orderByDesc('last_message_at')
            ->get()
            ->keyBy('id');

        $names = [];

        foreach ($conversations as $conversation) {
            foreach ($pairs->where('conversation_id', $conversation->id) as $pair) {
                $names[(int) $pair->contact_id][] = TicketPresenter::chatName($conversation);
            }
        }

        return $names;
    }

    /**
     * A person the logged-in admin may change; anyone else does not exist for them.
     */
    private function contact(int $contactId): Contact
    {
        $contact = WorkspaceScope::apply(Contact::query())->findOrFail($contactId);

        abort_unless(WorkspaceScope::canManageService($contact->workspace_id), 403);

        return $contact;
    }
}
