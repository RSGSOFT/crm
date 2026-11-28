<?php

declare(strict_types=1);

namespace App\Livewire\Panel\Knowledge;

use App\Enums\KnowledgeKind;
use App\Enums\KnowledgeStatus;
use App\Models\Bot;
use App\Models\KnowledgeDocument;
use App\Models\Product;
use App\Panel\BotScreens;
use App\Panel\KnowledgePresenter;
use App\Panel\WorkspaceScope;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A new knowledge document or an existing one. Saving changes the draft text
 * only: the bot uses it after "Make live" on the bot's Teach page.
 */
#[Layout('layouts.panel')]
class Form extends Component
{
    /** Empty while a new document is being created. */
    #[Locked]
    public ?int $documentId = null;

    /** The bot of a new document. The bot and the workspace of an existing document never move. */
    public string $bot = '';

    public string $title = '';

    public string $content = '';

    /** General knowledge, about a product, or the solution of a problem. */
    public string $kind = 'general';

    /** The product the document is about; empty for general knowledge. */
    public string $product = '';

    public ?string $notice = null;

    public function mount(?int $document = null): void
    {
        BotScreens::authorize();

        if ($document === null) {
            $bots = BotScreens::teachable();

            abort_if($bots === [], 403);

            $this->bot = count($bots) === 1 ? (string) array_key_first($bots) : '';

            return;
        }

        $this->documentId = $document;
        $record = $this->document();

        $this->bot = (string) $record->bot_id;
        $this->title = (string) $record->title;
        $this->content = (string) $record->content;
        $this->kind = $record->kind->value;
        $this->product = (string) ($record->product_id ?? '');
    }

    public function save(): void
    {
        $document = $this->document();

        $this->notice = null;
        $this->title = trim($this->title);

        $this->validate([
            // The workspace comes from the chosen bot; a bot the person may not teach is refused even if its id is posted by hand.
            'bot' => $document === null ? ['required', Rule::in(array_map('strval', array_keys(BotScreens::teachable())))] : [],
            'title' => ['required', 'string', 'max:255'],
            'content' => ['required', 'string', 'max:200000'],
            'kind' => ['required', Rule::enum(KnowledgeKind::class)],
            // A product of another workspace is refused even if its id is posted by hand.
            'product' => [
                Rule::requiredIf($this->kind !== KnowledgeKind::General->value),
                'nullable',
                Rule::in(array_map('strval', array_keys($this->products($document)))),
            ],
        ], [
            'kind.enum' => __('Choose one of the listed values.'),
            'product.in' => __('Choose a product from the list.'),
            'required' => __('This field is required.'),
            'max' => __('At most :max characters.'),
            'bot.in' => __('Choose one of the listed values.'),
        ]);

        $about = ['kind' => $this->kind, 'product_id' => $this->kind === KnowledgeKind::General->value || $this->product === '' ? null : (int) $this->product];

        if ($document === null) {
            $bot = Bot::findOrFail((int) $this->bot);

            abort_unless(WorkspaceScope::canTeach($bot->workspace_id), 403);

            KnowledgeDocument::create([
                'workspace_id' => $bot->workspace_id,
                'bot_id' => $bot->id,
                'title' => $this->title,
                'content' => $this->content,
                'source_type' => 'text',
                'created_by' => WorkspaceScope::user()?->id,
            ] + $about);

            session()->flash('notice', __('Saved as a draft. The bot uses it after "Make live" on its Teach page.'));

            $this->redirectRoute('panel.knowledge.index');

            return;
        }

        $changes = ['title' => $this->title, 'content' => $this->content] + $about;

        // Editing a removed document brings it back as a draft for the next release.
        if ($document->status === KnowledgeStatus::Archived) {
            $changes['status'] = KnowledgeStatus::Draft;
        }

        $document->update($changes);

        $this->notice = __('Draft saved. The bot uses the new text after "Make live" on its Teach page.');
    }

    /**
     * Only a draft that was never live; a published document is removed from search instead.
     */
    public function delete(): void
    {
        $document = $this->document();

        abort_unless($document !== null && KnowledgePresenter::canDelete($document), 403);

        $document->delete();

        session()->flash('notice', __('Removed'));

        $this->redirectRoute('panel.knowledge.index');
    }

    public function render(): View
    {
        $document = $this->document();

        return view('livewire.panel.knowledge.form', [
            'document' => $document,
            'bots' => $document === null ? BotScreens::teachable() : [$document->bot_id => (string) $document->bot?->name],
            'canDelete' => $document !== null && KnowledgePresenter::canDelete($document),
            'kinds' => KnowledgeKind::options(),
            'products' => $this->products($document),
        ])->title($document === null ? __('New knowledge document') : __('Knowledge'));
    }

    /**
     * Products the document can be about: those of the workspace of its bot (of the chosen bot for a new one).
     *
     * @return array<int, string>
     */
    private function products(?KnowledgeDocument $document): array
    {
        $workspaceId = $document?->workspace_id
            ?? (ctype_digit($this->bot) && array_key_exists((int) $this->bot, BotScreens::teachable()) ? Bot::whereKey((int) $this->bot)->value('workspace_id') : null);

        if ($workspaceId === null) {
            return [];
        }

        return WorkspaceScope::apply(Product::query())
            ->where('workspace_id', $workspaceId)
            ->orderBy('name')
            ->get()
            ->mapWithKeys(fn (Product $product): array => [$product->id => $product->fullName()])
            ->all();
    }

    /**
     * The document being edited (none while creating), only for those who may teach its bot.
     */
    private function document(): ?KnowledgeDocument
    {
        BotScreens::authorize();

        if ($this->documentId === null) {
            abort_if(BotScreens::teachable() === [], 403);

            return null;
        }

        $document = KnowledgePresenter::query()->with('bot:id,name')->findOrFail($this->documentId);

        abort_unless(WorkspaceScope::canTeach($document->workspace_id), 403);

        return $document;
    }
}
