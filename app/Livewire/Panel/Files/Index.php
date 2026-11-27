<?php

declare(strict_types=1);

namespace App\Livewire\Panel\Files;

use App\Models\File;
use App\Panel\BotScreens;
use App\Panel\WorkspaceScope;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * Files the bot can send to clients. They are added in Telegram, not here:
 * the server keeps only Telegram's id of each file.
 */
#[Layout('layouts.panel')]
class Index extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    /** The file whose name and description are being edited. */
    public ?int $editing = null;

    public string $editName = '';

    public string $editDescription = '';

    public ?string $notice = null;

    public function mount(): void
    {
        BotScreens::authorize();
    }

    public function updated(string $property): void
    {
        if ($property === 'search') {
            $this->resetPage();
        }
    }

    public function edit(int $fileId): void
    {
        $file = $this->file($fileId);

        $this->editing = $file->id;
        $this->editName = (string) $file->name;
        $this->editDescription = (string) $file->description;
        $this->resetErrorBag();
    }

    public function cancel(): void
    {
        $this->editing = null;
        $this->resetErrorBag();
    }

    public function save(): void
    {
        $file = $this->file((int) $this->editing);

        $this->editName = trim($this->editName);
        $this->editDescription = trim($this->editDescription);

        $this->validate([
            'editName' => ['required', 'string', 'max:255'],
            'editDescription' => ['nullable', 'string', 'max:1000'],
        ], [
            'required' => __('This field is required.'),
            'max' => __('At most :max characters.'),
        ]);

        $file->update([
            'name' => $this->editName,
            'description' => $this->editDescription === '' ? null : $this->editDescription,
        ]);

        $this->editing = null;
        $this->notice = __('Saved');
    }

    /**
     * The bot will no longer be able to send the file. The file itself stays in Telegram.
     */
    public function remove(int $fileId): void
    {
        $this->file($fileId)->delete();

        if ($this->editing === $fileId) {
            $this->editing = null;
        }

        $this->notice = __('Removed');
    }

    public function render(): View
    {
        BotScreens::authorize();

        $files = WorkspaceScope::apply(File::query())
            ->with('bot:id,name')
            ->when(trim($this->search) !== '', fn (Builder $query) => $query->where('name', 'like', '%'.addcslashes(trim($this->search), '%_\\').'%'))
            ->orderBy('name')
            ->paginate(25);

        return view('livewire.panel.files.index', ['files' => $files])->title(__('Files'));
    }

    /**
     * A file the person may change; a file of another workspace does not exist for them.
     */
    private function file(int $fileId): File
    {
        BotScreens::authorize();

        $file = WorkspaceScope::apply(File::query())->findOrFail($fileId);

        abort_unless(WorkspaceScope::canTeach($file->workspace_id), 403);

        return $file;
    }
}
