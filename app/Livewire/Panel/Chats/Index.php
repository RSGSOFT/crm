<?php

declare(strict_types=1);

namespace App\Livewire\Panel\Chats;

use App\Crm\Clients;
use App\Enums\CaseStatus;
use App\Enums\ChatPurpose;
use App\Enums\ChatType;
use App\Enums\ConversationSource;
use App\Models\Bot;
use App\Models\Company;
use App\Models\CompanyLocation;
use App\Models\Conversation;
use App\Models\Tag;
use App\Panel\WorkspaceScope;
use App\Speech\SpeechToText;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Every real chat of the bot: groups and private chats. For each chat an admin
 * sets whether voice messages are turned into text, what the chat is for and
 * which client it belongs to.
 */
#[Layout('layouts.panel')]
class Index extends Component
{
    use WithPagination;

    #[Url]
    public string $kind = '';

    #[Url]
    public string $purpose = '';

    #[Url]
    public string $search = '';

    #[Url]
    public string $tag = '';

    /** Name of a tag being added to the list. */
    public string $newTag = '';

    /** @var list<string> ids of the tags ticked for the chat being edited */
    public array $editTags = [];

    /** The chat whose purpose and client are being edited. */
    public ?int $editing = null;

    public string $editPurpose = 'client';

    public string $editCompany = '';

    public string $editLocation = '';

    /** Name of the client proposed from the group's name; the admin confirms by saving. */
    public string $suggested = '';

    /** Name for a client created right from the chat. */
    public string $editClientName = '';

    public ?string $notice = null;

    public function updated(string $property): void
    {
        if (in_array($property, ['kind', 'purpose', 'search', 'tag'], true)) {
            $this->resetPage();
        }

        if ($property === 'editCompany') {
            $this->editLocation = '';
            $this->suggested = '';
        }
    }

    /**
     * Voice messages of one chat: "bot" (as set for the bot), "1" (listen) or "0" (do not listen).
     */
    public function setVoice(int $chatId, string $value): void
    {
        $chat = $this->chat($chatId);

        $chat->update(['listen_voice' => match ($value) {
            '1' => true,
            '0' => false,
            default => null,
        }]);

        $this->notice = __('Saved');
    }

    /**
     * The bot in one client chat (sorts it into tickets, asks the client, tells about new tickets):
     * "client" (as set for the client), "1" (on) or "0" (off). Switched on, it starts from the next message:
     * what was written before never turns into tickets by itself.
     */
    public function setTickets(int $chatId, string $value): void
    {
        $chat = $this->chat($chatId);
        $wasOn = $chat->createsTicketsAutomatically();

        $chat->auto_tickets = match ($value) {
            '1' => true,
            '0' => false,
            default => null,
        };

        if (! $wasOn && $chat->createsTicketsAutomatically()) {
            $chat->sorted_until_message_id = $chat->messages()->max('id');
            $chat->clarifications_asked = 0;
        }

        $chat->save();

        $this->notice = __('Saved');
    }

    /**
     * The setting every chat of a bot follows unless it has its own: "default", "1" or "0".
     */
    public function setBotVoice(int $botId, string $value): void
    {
        $bot = WorkspaceScope::apply(Bot::query())->findOrFail($botId);

        abort_unless(WorkspaceScope::canTeach($bot->workspace_id), 403);

        $bot->update(['listen_voice' => match ($value) {
            '1' => true,
            '0' => false,
            default => null,
        }]);

        $this->notice = __('Saved');
    }

    /**
     * Adds a tag to the list admins pick from.
     */
    public function addTag(): void
    {
        $workspaceId = array_key_first(WorkspaceScope::serviceWorkspaces());

        abort_if($workspaceId === null, 403);

        $name = trim((string) preg_replace('/\s+/u', ' ', $this->newTag));

        $this->resetErrorBag('newTag');

        if ($name === '' || mb_strlen($name) > 64) {
            $this->addError('newTag', __('A tag needs a name of at most 64 characters.'));

            return;
        }

        // Compared in PHP: database case folding of Cyrillic differs between MySQL and SQLite.
        $exists = Tag::where('workspace_id', $workspaceId)->get()->contains(fn (Tag $tag): bool => mb_strtolower($tag->name) === mb_strtolower($name));

        if ($exists) {
            $this->addError('newTag', __('This tag already exists.'));

            return;
        }

        Tag::create(['workspace_id' => $workspaceId, 'name' => $name]);
        $this->newTag = '';
        $this->notice = __('Saved');
    }

    /**
     * Deletes a tag everywhere: it is taken off every chat that had it.
     */
    public function removeTag(int $tagId): void
    {
        $tag = WorkspaceScope::apply(Tag::query())->findOrFail($tagId);

        abort_unless(WorkspaceScope::canManageService($tag->workspace_id), 403);

        $tag->delete();

        if ($this->tag === (string) $tagId) {
            $this->tag = '';
        }

        $this->notice = __('Removed');
    }

    public function edit(int $chatId): void
    {
        $chat = $this->chat($chatId);

        $this->editing = $chat->id;
        $this->editPurpose = $chat->purpose->value;
        $this->editCompany = (string) ($chat->company_id ?? '');
        $this->editLocation = (string) ($chat->company_location_id ?? '');
        $this->editClientName = trim((string) $chat->title);
        $this->resetErrorBag('editClientName');
        $this->editTags = $chat->tags()->pluck('tags.id')->map(fn ($id): string => (string) $id)->all();
        $this->suggested = '';

        // "Korzinka Sergeli" most likely belongs to the client "Korzinka": offer it, the admin decides.
        if ($chat->company_id === null && $chat->isGroup() && in_array($chat->purpose, [ChatPurpose::New, ChatPurpose::Client], true)) {
            $title = mb_strtolower($this->editClientName);
            $matches = array_filter($this->companies($chat->workspace_id), fn (string $name): bool => trim($name) !== '' && str_starts_with($title, mb_strtolower(trim($name))));

            if ($matches !== []) {
                uasort($matches, fn (string $a, string $b): int => mb_strlen($b) <=> mb_strlen($a));
                $this->editCompany = (string) array_key_first($matches);
                $this->editPurpose = ChatPurpose::Client->value;
                $this->suggested = (string) reset($matches);
            }
        }
    }

    public function cancel(): void
    {
        $this->editing = null;
        $this->suggested = '';
    }

    /**
     * Creates the client for the chat being edited and selects it. A client with the same name is reused.
     */
    public function createClient(): void
    {
        $chat = $this->chat((int) $this->editing);
        $name = trim((string) preg_replace('/\s+/u', ' ', $this->editClientName));

        $this->resetErrorBag('editClientName');

        if ($name === '' || mb_strlen($name) > 255) {
            $this->addError('editClientName', __('A client needs a name of at most 255 characters.'));

            return;
        }

        [$company, $created] = app(Clients::class)->findOrCreate($chat->workspace_id, $name);

        $this->editPurpose = ChatPurpose::Client->value;
        $this->editCompany = (string) $company->id;
        $this->editLocation = '';
        $this->notice = $created
            ? __('Client created and selected. Press Save to link it to this chat.')
            : __('A client with this name already exists. It is selected. Press Save to link it to this chat.');
    }

    public function save(): void
    {
        $chat = $this->chat((int) $this->editing);

        $purpose = ChatPurpose::from($this->editPurpose);
        $companyId = $purpose === ChatPurpose::Client && ctype_digit($this->editCompany) ? (int) $this->editCompany : null;
        $locationId = $companyId !== null && ctype_digit($this->editLocation) ? (int) $this->editLocation : null;

        abort_unless($companyId === null || array_key_exists($companyId, $this->companies($chat->workspace_id)), 403);
        abort_unless($locationId === null || array_key_exists($locationId, $this->locations($companyId)), 403);

        $tagIds = array_map('intval', array_filter($this->editTags, 'ctype_digit'));
        $allowed = Tag::where('workspace_id', $chat->workspace_id)->pluck('id')->all();

        abort_unless(array_diff($tagIds, $allowed) === [], 403);

        $previous = $chat->company_id !== $companyId ? $chat->company : null;

        // What was written before the chat became a client chat never turns into tickets by itself.
        $becameClientChat = $purpose === ChatPurpose::Client && $chat->purpose !== ChatPurpose::Client;

        $chat->update(['purpose' => $purpose, 'company_id' => $companyId, 'company_location_id' => $locationId]
            + ($becameClientChat ? ['sorted_until_message_id' => $chat->messages()->max('id')] : []));

        // A client that was made from this group's name and is now used by nothing is not kept.
        app(Clients::class)->dropIfUnused($previous);
        $chat->tags()->sync($tagIds);

        // Open tickets of the chat follow it; closed ones keep the client they had.
        $chat->cases()->where('status', CaseStatus::Open)->update(['company_id' => $companyId, 'company_location_id' => $locationId]);

        $this->editing = null;
        $this->suggested = '';
        $this->notice = __('Saved');
    }

    public function render(SpeechToText $speech): View
    {
        $chats = WorkspaceScope::apply(Conversation::query())
            ->where('source', ConversationSource::Live)
            ->with(['bot', 'contact', 'company', 'location', 'tags'])
            ->when(ctype_digit($this->tag), fn (Builder $query) => $query->whereHas('tags', fn (Builder $tags) => $tags->whereKey((int) $this->tag)))
            ->when(ChatType::tryFrom($this->kind) !== null, fn (Builder $query) => $query->where('chat_type', $this->kind))
            ->when(ChatPurpose::tryFrom($this->purpose) !== null, fn (Builder $query) => $query->where('purpose', $this->purpose))
            ->when(trim($this->search) !== '', fn (Builder $query) => $query->where('title', 'like', '%'.addcslashes(trim($this->search), '%_\\').'%'))
            ->orderByDesc('last_message_at')
            ->paginate(25);

        $editingChat = $this->editing === null ? null : $chats->getCollection()->firstWhere('id', $this->editing);

        return view('livewire.panel.chats.index', [
            'chats' => $chats,
            'bots' => WorkspaceScope::apply(Bot::query())->orderBy('id')->get(),
            'speechReady' => $speech->isConfigured(),
            'platformListens' => (bool) config('bots.voice.listen'),
            'purposes' => ChatPurpose::options(),
            'newGroups' => WorkspaceScope::apply(Conversation::query())->where('source', ConversationSource::Live)->where('purpose', ChatPurpose::New)->count(),
            'tags' => WorkspaceScope::apply(Tag::query())->withCount('conversations')->orderBy('name')->get(),
            'canManageTags' => WorkspaceScope::serviceWorkspaces() !== [],
            'companies' => $editingChat === null ? [] : $this->companies($editingChat->workspace_id),
            'locations' => ctype_digit($this->editCompany) ? $this->locations((int) $this->editCompany) : [],
        ])->title(__('Conversations'));
    }

    /**
     * A real chat the person may change; anything else does not exist for them.
     */
    private function chat(int $chatId): Conversation
    {
        $chat = WorkspaceScope::apply(Conversation::query())->where('source', ConversationSource::Live)->findOrFail($chatId);

        abort_unless(WorkspaceScope::canManageService($chat->workspace_id), 403);

        return $chat;
    }

    /**
     * @return array<int, string>
     */
    private function companies(int $workspaceId): array
    {
        return WorkspaceScope::apply(Company::query())->where('workspace_id', $workspaceId)->orderBy('name')->pluck('name', 'id')->all();
    }

    /**
     * @return array<int, string>
     */
    private function locations(?int $companyId): array
    {
        if ($companyId === null || ! WorkspaceScope::apply(Company::query())->whereKey($companyId)->exists()) {
            return [];
        }

        return CompanyLocation::where('company_id', $companyId)->orderBy('name')->pluck('name', 'id')->all();
    }
}
