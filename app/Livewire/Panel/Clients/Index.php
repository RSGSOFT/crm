<?php

declare(strict_types=1);

namespace App\Livewire\Panel\Clients;

use App\Enums\CaseStatus;
use App\Enums\CompanyType;
use App\Enums\ConversationSource;
use App\Models\Company;
use App\Panel\WorkspaceScope;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Clients: companies and their shops or branches. Everyone in the workspace
 * sees the list; an admin adds and edits. A company is never deleted here:
 * its tickets and chats would lose their client.
 */
#[Layout('layouts.panel')]
class Index extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $type = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'type'], true)) {
            $this->resetPage();
        }
    }

    public function render(): View
    {
        $clients = WorkspaceScope::apply(Company::query())
            ->withCount([
                'locations',
                'conversations' => fn (Builder $query) => $query->where('source', ConversationSource::Live),
                'tickets as open_tickets_count' => fn (Builder $query) => $query->where('status', CaseStatus::Open),
            ])
            ->when(trim($this->search) !== '', fn (Builder $query) => $query->where('name', 'like', '%'.addcslashes(trim($this->search), '%_\\').'%'))
            ->when(CompanyType::tryFrom($this->type) !== null, fn (Builder $query) => $query->where('type', $this->type))
            ->orderBy('name')
            ->paginate(25);

        return view('livewire.panel.clients.index', [
            'clients' => $clients,
            'canCreate' => WorkspaceScope::teachableWorkspaces() !== [],
            'types' => CompanyType::options(),
        ])->title(__('Clients'));
    }
}
