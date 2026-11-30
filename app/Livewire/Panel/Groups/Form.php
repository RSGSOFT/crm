<?php

declare(strict_types=1);

namespace App\Livewire\Panel\Groups;

use App\Crm\TicketPresenter;
use App\Enums\ChatPurpose;
use App\Enums\ConversationSource;
use App\Models\Conversation;
use App\Models\Profile;
use App\Panel\BriefOutline;
use App\Panel\WorkspaceScope;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One of our own groups: its name for us, who answers for it, and the description for the model.
 */
#[Layout('layouts.panel')]
class Form extends Component
{
    #[Locked]
    public int $chatId;

    public string $displayName = '';

    public string $purpose = 'internal';

    public string $responsible = '';

    public string $brief = '';

    public function mount(int $chat): void
    {
        $this->chatId = $chat;
        $group = $this->group();

        $this->displayName = (string) $group->display_name;
        $this->purpose = $group->purpose->value;
        $this->responsible = (string) ($group->responsible_contact_id ?? '');
        $this->brief = Profile::briefOf(Profile::GROUP, $group->id);
    }

    /**
     * Puts the headings into an empty description, so the admin only fills them in.
     */
    public function insertOutline(): void
    {
        $this->group();

        if (trim($this->brief) === '') {
            $this->brief = BriefOutline::group();
        }
    }

    public function save(): void
    {
        $group = $this->group();

        $this->displayName = trim($this->displayName);

        $this->validate([
            'displayName' => ['nullable', 'string', 'max:255'],
            // Making it a client chat is done on the Chats page, where the client is chosen too.
            'purpose' => ['required', Rule::in(array_map(fn (ChatPurpose $purpose): string => $purpose->value, Index::PURPOSES))],
            // An employee of another workspace is refused even if the id is posted by hand.
            'responsible' => ['nullable', Rule::in(array_map('strval', array_keys(TicketPresenter::staffOptions($group->workspace_id))))],
            'brief' => ['nullable', 'string', 'max:'.Profile::BRIEF_LENGTH],
        ], [
            'max' => __('At most :max characters.'),
            'purpose.in' => __('Choose one of the listed values.'),
            'responsible.in' => __('Choose one of the listed values.'),
        ]);

        $group->update([
            'display_name' => $this->displayName === '' ? null : $this->displayName,
            'purpose' => $this->purpose,
            'responsible_contact_id' => $this->responsible === '' ? null : (int) $this->responsible,
        ]);

        Profile::writeBrief(Profile::GROUP, $group->id, $group->workspace_id, $this->brief);

        session()->flash('notice', __('Saved'));

        $this->redirectRoute('panel.groups.index');
    }

    public function render(): View
    {
        $group = $this->group();

        return view('livewire.panel.groups.form', [
            'group' => $group,
            'purposes' => collect(Index::PURPOSES)->mapWithKeys(fn (ChatPurpose $purpose): array => [$purpose->value => $purpose->label()])->all(),
            'employees' => TicketPresenter::staffOptions($group->workspace_id),
        ])->title(__('RSG groups'));
    }

    /**
     * One of our own groups, for a person who manages its workspace; anything else does not exist for them.
     */
    private function group(): Conversation
    {
        $group = WorkspaceScope::apply(Conversation::query())
            ->where('source', ConversationSource::Live)
            ->whereIn('purpose', Index::PURPOSES)
            ->findOrFail($this->chatId);

        abort_unless(WorkspaceScope::canManageService($group->workspace_id), 403);

        return $group;
    }
}
