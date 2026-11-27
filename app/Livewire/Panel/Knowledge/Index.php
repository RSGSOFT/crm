<?php

declare(strict_types=1);

namespace App\Livewire\Panel\Knowledge;

use App\Enums\KnowledgeStatus;
use App\Models\KnowledgeDocument;
use App\Panel\BotScreens;
use App\Panel\KnowledgePresenter;
use App\Panel\WorkspaceScope;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Builder;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The knowledge documents of the bots. Editing changes the draft text only;
 * the bot searches the new text after the bot's next release ("Make live").
 *
 * Documents shared by a whole workspace are outside releases and are managed
 * from the console, so they are not listed here.
 */
#[Layout('layouts.panel')]
class Index extends Component
{
    use WithPagination;

    #[Url]
    public string $search = '';

    #[Url]
    public string $bot = '';

    public ?string $notice = null;

    public function mount(): void
    {
        BotScreens::authorize();
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'bot'], true)) {
            $this->resetPage();
        }
    }

    /**
     * The bot stops finding the document after the next "Make live". The text is kept.
     */
    public function archive(int $documentId): void
    {
        $document = $this->document($documentId);

        abort_unless($document->status === KnowledgeStatus::Published && ! $document->archive_requested, 403);

        $document->update(['archive_requested' => true]);
        $this->notice = __('Saved');
    }

    /**
     * Takes back "remove from search"; a removed document returns as a draft for the next release.
     */
    public function restore(int $documentId): void
    {
        $document = $this->document($documentId);

        abort_unless($document->archive_requested || $document->status === KnowledgeStatus::Archived, 403);

        $document->update([
            'archive_requested' => false,
            'status' => $document->status === KnowledgeStatus::Archived ? KnowledgeStatus::Draft : $document->status,
        ]);
        $this->notice = __('Saved');
    }

    /**
     * Only a draft that was never live; a published document is removed from search instead.
     */
    public function delete(int $documentId): void
    {
        $document = $this->document($documentId);

        abort_unless(KnowledgePresenter::canDelete($document), 403);

        $document->delete();
        $this->notice = __('Removed');
    }

    public function render(): View
    {
        BotScreens::authorize();

        $documents = KnowledgePresenter::query()
            ->with(['bot:id,name', 'publishedRevision'])
            ->when(ctype_digit($this->bot), fn (Builder $query) => $query->where('bot_id', (int) $this->bot))
            ->when(trim($this->search) !== '', fn (Builder $query) => $query->where('title', 'like', '%'.addcslashes(trim($this->search), '%_\\').'%'))
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->paginate(25);

        return view('livewire.panel.knowledge.index', [
            'documents' => $documents,
            'bots' => BotScreens::visible(),
            'canCreate' => BotScreens::teachable() !== [],
        ])->title(__('Knowledge'));
    }

    /**
     * A document the person may change; a document of another workspace does not exist for them.
     */
    private function document(int $documentId): KnowledgeDocument
    {
        BotScreens::authorize();

        $document = KnowledgePresenter::query()->findOrFail($documentId);

        abort_unless(WorkspaceScope::canTeach($document->workspace_id), 403);

        return $document;
    }
}
