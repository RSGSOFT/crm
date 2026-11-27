<?php

declare(strict_types=1);

namespace App\Livewire\Panel;

use App\Enums\CaseStatus;
use App\Enums\ContactKind;
use App\Filament\Support\WorkspaceScope;
use App\Models\Company;
use App\Models\Contact;
use App\Models\ConversationCase;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

#[Layout('layouts.panel')]
class Dashboard extends Component
{
    public function render(): View
    {
        $open = WorkspaceScope::apply(ConversationCase::query())->where('status', CaseStatus::Open);

        return view('livewire.panel.dashboard', [
            'stats' => [
                ['label' => __('Open tickets'), 'value' => (clone $open)->count()],
                ['label' => __('Waiting for a first answer'), 'value' => (clone $open)->whereNull('first_reply_at')->count()],
                ['label' => __('Clients'), 'value' => WorkspaceScope::apply(Company::query())->count()],
                ['label' => __('Our employees'), 'value' => WorkspaceScope::apply(Contact::query())->where('kind', ContactKind::Staff)->count()],
            ],
            'tickets' => (clone $open)->with(['company', 'conversation.contact'])->orderByDesc('last_message_at')->limit(8)->get(),
        ])->title(__('Overview'));
    }
}
