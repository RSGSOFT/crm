<?php

declare(strict_types=1);

namespace App\Livewire\Panel\Groups;

use App\Enums\ChatPurpose;
use App\Enums\ConversationSource;
use App\Models\Conversation;
use App\Models\Profile;
use App\Panel\WorkspaceScope;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Our own Telegram groups: operators, management, internal. For each one an
 * admin writes what the group is for, so the model understands what it reads there.
 * A new group first waits on the Chats page; marked as ours, it appears here.
 */
#[Layout('layouts.panel')]
class Index extends Component
{
    /** @var list<ChatPurpose> */
    public const array PURPOSES = [ChatPurpose::Operators, ChatPurpose::Teaching, ChatPurpose::Management, ChatPurpose::Accounting, ChatPurpose::Internal];

    public function mount(): void
    {
        abort_unless(WorkspaceScope::seesStaffScreens(), 403);
    }

    public function render(): View
    {
        abort_unless(WorkspaceScope::seesStaffScreens(), 403);

        $groups = WorkspaceScope::apply(Conversation::query())
            ->where('source', ConversationSource::Live)
            ->whereIn('purpose', self::PURPOSES)
            ->with(['tags', 'responsible'])
            ->orderBy('purpose')
            ->orderBy('title')
            ->get();

        return view('livewire.panel.groups.index', [
            'groups' => $groups,
            'briefs' => Profile::where('subject_type', Profile::GROUP)->whereIn('subject_id', $groups->pluck('id'))->pluck('brief', 'subject_id'),
        ])->title(__('RSG groups'));
    }
}
