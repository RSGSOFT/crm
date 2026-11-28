<?php

declare(strict_types=1);

namespace App\Livewire\Panel\Settings;

use App\Models\Profile;
use App\Models\Workspace;
use App\Panel\BriefOutline;
use App\Panel\WorkspaceScope;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Settings: what our own company is, written for the model. Admins only.
 */
#[Layout('layouts.panel')]
class OurCompany extends Component
{
    public string $brief = '';

    public ?string $notice = null;

    public function mount(): void
    {
        $this->brief = Profile::briefOf(Profile::OUR_COMPANY, $this->workspaceId());
    }

    public function insertOutline(): void
    {
        $this->workspaceId();

        if (trim($this->brief) === '') {
            $this->brief = BriefOutline::ourCompany();
        }
    }

    public function save(): void
    {
        $workspaceId = $this->workspaceId();

        $this->validate(['brief' => ['nullable', 'string', 'max:'.Profile::BRIEF_LENGTH]], ['max' => __('At most :max characters.')]);

        Profile::writeBrief(Profile::OUR_COMPANY, $workspaceId, $workspaceId, $this->brief);

        $this->notice = __('Saved');
    }

    public function render(): View
    {
        return view('livewire.panel.settings.our-company', [
            'workspace' => Workspace::find($this->workspaceId()),
        ])->title(__('Our company'));
    }

    /**
     * The workspace the person manages; nobody else gets here.
     */
    private function workspaceId(): int
    {
        $workspaceId = array_key_first(WorkspaceScope::teachableWorkspaces());

        abort_if($workspaceId === null, 403);

        return $workspaceId;
    }
}
