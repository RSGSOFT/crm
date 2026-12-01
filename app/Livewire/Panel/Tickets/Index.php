<?php

declare(strict_types=1);

namespace App\Livewire\Panel\Tickets;

use App\Crm\TicketPresenter;
use App\Enums\CaseStatus;
use App\Models\ConversationCase;
use App\Models\Tag;
use App\Panel\WorkspaceScope;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The queue of tickets. Open ones first by default.
 */
#[Layout('layouts.panel')]
class Index extends Component
{
    use WithPagination;

    #[Url]
    public string $status = 'open';

    #[Url]
    public string $company = '';

    #[Url]
    public string $employee = '';

    #[Url]
    public string $search = '';

    #[Url]
    public string $tag = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['status', 'company', 'employee', 'search', 'tag'], true)) {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        $tickets = WorkspaceScope::apply(ConversationCase::query())
            ->with(['conversation.contact', 'conversation.tags', 'company', 'assignee', 'category'])
            ->when(ctype_digit($this->tag), fn (Builder $query) => $query->whereHas('conversation.tags', fn (Builder $tags) => $tags->whereKey((int) $this->tag)))
            ->when(CaseStatus::tryFrom($this->status) !== null, fn (Builder $query) => $query->where('status', $this->status))
            ->when(ctype_digit($this->company), fn (Builder $query) => $query->where('company_id', (int) $this->company))
            ->when(ctype_digit($this->employee), fn (Builder $query) => $query->where('assigned_contact_id', (int) $this->employee))
            ->when(trim($this->search) !== '', fn (Builder $query) => $query->where('topic', 'like', '%'.addcslashes(trim($this->search), '%_\\').'%'))
            ->orderByDesc('last_message_at')
            ->paginate(25);

        return view('livewire.panel.tickets.index', [
            'tickets' => $tickets,
            'statuses' => TicketPresenter::statusOptions(),
            'companies' => TicketPresenter::companyOptions(),
            'employees' => TicketPresenter::staffOptions(),
            'tags' => WorkspaceScope::apply(Tag::query())->orderBy('name')->pluck('name', 'id')->all(),
        ])->title(__('Tickets'));
    }
}
