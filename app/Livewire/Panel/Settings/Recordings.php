<?php

declare(strict_types=1);

namespace App\Livewire\Panel\Settings;

use App\Panel\WorkspaceScope;
use App\Speech\VoiceLimits;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Settings: the shortest and the longest voice and video recording that is turned into text. Admins only.
 */
#[Layout('layouts.panel')]
class Recordings extends Component
{
    public string $voiceMin = '';

    public string $voiceMax = '';

    public string $videoMin = '';

    public string $videoMax = '';

    public ?string $notice = null;

    public function mount(): void
    {
        $limits = VoiceLimits::of($this->workspaceId());

        $this->voiceMin = (string) $limits[VoiceLimits::VOICE]['min'];
        $this->voiceMax = (string) $limits[VoiceLimits::VOICE]['max'];
        $this->videoMin = (string) $limits[VoiceLimits::VIDEO]['min'];
        $this->videoMax = (string) $limits[VoiceLimits::VIDEO]['max'];
    }

    public function save(): void
    {
        $workspaceId = $this->workspaceId();
        $this->notice = null;

        $ceiling = VoiceLimits::ceiling();
        $shortest = ['required', 'integer', 'min:0', 'max:'.$ceiling];
        $longest = ['required', 'integer', 'min:1', 'max:'.$ceiling];

        $this->validate([
            'voiceMin' => $shortest,
            'voiceMax' => [...$longest, 'gte:voiceMin'],
            'videoMin' => $shortest,
            'videoMax' => [...$longest, 'gte:videoMin'],
        ], [
            'required' => __('Enter a number of seconds.'),
            'integer' => __('Enter a number of seconds.'),
            'min' => __('Not less than :min.'),
            'max' => __('Not more than :max seconds.'),
            'gte' => __('The longest cannot be less than the shortest.'),
        ]);

        VoiceLimits::save($workspaceId, [
            VoiceLimits::VOICE => ['min' => (int) $this->voiceMin, 'max' => (int) $this->voiceMax],
            VoiceLimits::VIDEO => ['min' => (int) $this->videoMin, 'max' => (int) $this->videoMax],
        ]);

        $this->notice = __('Saved');
    }

    public function render(): View
    {
        return view('livewire.panel.settings.recordings', [
            'ceiling' => VoiceLimits::ceiling(),
        ])->title(__('Voice and video'));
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
