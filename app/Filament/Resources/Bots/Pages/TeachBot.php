<?php

declare(strict_types=1);

namespace App\Filament\Resources\Bots\Pages;

use App\Evals\EvalRunner;
use App\Evals\Exceptions\NoEvalCases;
use App\Filament\Resources\Bots\BotResource;
use App\Filament\Resources\EvalRuns\EvalRunResource;
use App\Filament\Support\WorkspaceScope;
use App\Jobs\RunEvalStep;
use App\Models\Bot;
use App\Models\BotRelease;
use App\Releases\Exceptions\NothingToPublish;
use App\Releases\Exceptions\NothingToRollBack;
use App\Releases\Exceptions\PublishBlocked;
use App\Releases\Exceptions\ReleaseConflict;
use App\Releases\ReleaseManager;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Infolists\Components\TextEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\EditRecord;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Livewire\Attributes\Locked;

/**
 * Where a bot is taught: its draft prompt is edited here, and the draft
 * together with the edited knowledge is made live as one release, or undone.
 *
 * Saving changes only the draft. The live bot changes only on "Make live".
 */
class TeachBot extends EditRecord
{
    protected static string $resource = BotResource::class;

    /** The release that was live when this page was opened; publishing is refused if it changed since. */
    #[Locked]
    public int $seenReleaseId = 0;

    public function mount(int|string $record): void
    {
        parent::mount($record);

        $this->seenReleaseId = (int) $this->bot()->current_release_id;
    }

    public function getTitle(): string|Htmlable
    {
        return __('Teach').': '.$this->bot()->name;
    }

    public function getBreadcrumb(): string
    {
        return __('Teach');
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make(__('Instructions for the bot (draft)'))
                    ->description(__('Who the bot is, how it talks, what it must and must not do. Customers see changes only after "Make live".'))
                    ->schema([
                        Textarea::make('system_prompt')
                            ->hiddenLabel()
                            ->required()
                            ->rows(18)
                            ->maxLength(60000),
                    ]),

                Section::make(__('Examples of good answers'))
                    ->description(__('A few short examples of tone. Never put prices or other facts here: facts belong in the knowledge base.'))
                    ->collapsed()
                    ->schema([
                        Repeater::make('examples')
                            ->hiddenLabel()
                            ->maxItems((int) config('bots.teaching.max_examples'))
                            ->addActionLabel(__('Add an example'))
                            ->schema([
                                Textarea::make('user')->label(__('The customer writes'))->required()->rows(2)->maxLength(1000),
                                Textarea::make('assistant')->label(__('A good answer'))->required()->rows(3)->maxLength(2000),
                            ]),
                    ]),

                Section::make(__('Waiting to go live'))
                    ->schema([
                        TextEntry::make('pending')
                            ->hiddenLabel()
                            ->state(fn (): array => $this->pendingLines())
                            ->listWithLineBreaks()
                            ->bulleted()
                            ->placeholder(__('Nothing is waiting. The live bot has every change.')),
                        TextEntry::make('gate')
                            ->label(__('Test questions'))
                            ->state(fn (): array => $this->gateLines())
                            ->listWithLineBreaks()
                            ->bulleted()
                            ->color(fn (): string => $this->gateBlocks() ? 'danger' : 'success')
                            ->visible(fn (): bool => $this->pendingLines() !== []),
                    ]),

                Section::make(__('Releases'))
                    ->collapsed()
                    ->schema([
                        TextEntry::make('releases')
                            ->hiddenLabel()
                            ->state(fn (): array => $this->releaseLines())
                            ->listWithLineBreaks()
                            ->placeholder(__('Nothing has been made live yet.')),
                    ]),
            ]);
    }

    /**
     * The form edits the draft prompt, not the bot itself.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $draft = app(ReleaseManager::class)->draft($this->bot(), WorkspaceScope::user());

        return [
            'system_prompt' => (string) $draft->system_prompt,
            'examples' => array_values($draft->examples ?? []),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        app(ReleaseManager::class)->draft($this->bot(), WorkspaceScope::user())->update([
            'system_prompt' => trim((string) $data['system_prompt']),
            'examples' => array_values($data['examples'] ?? []),
        ]);

        return $record;
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return __('Draft saved. The live bot has not changed.');
    }

    protected function getRedirectUrl(): ?string
    {
        return null;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('test')
                ->label(__('Test chat'))
                ->icon(Heroicon::OutlinedChatBubbleBottomCenterText)
                ->color('gray')
                ->url(fn (): string => BotResource::getUrl('test', ['record' => $this->getRecord()])),

            Action::make('check')
                ->label(__('Run the check'))
                ->icon(Heroicon::OutlinedBeaker)
                ->color('gray')
                ->requiresConfirmation()
                ->modalHeading(__('Run the test questions?'))
                ->modalDescription(__('Every test question is answered by the live bot and by your draft, and a checker model judges the answers. It takes a few minutes and uses the Claude API (costs money).'))
                ->modalSubmitActionLabel(__('Run the check'))
                ->action(function (): void {
                    $this->runCheck();
                }),

            Action::make('publish')
                ->label(__('Make live'))
                ->icon(Heroicon::OutlinedRocketLaunch)
                ->visible(fn (): bool => WorkspaceScope::canPublish($this->bot()->workspace_id))
                ->modalHeading(__('Make the changes live?'))
                ->modalDescription(__('The draft instructions and every edited knowledge document go live together. You can undo this with "Undo release".'))
                ->modalSubmitActionLabel(__('Make live'))
                ->schema([
                    Textarea::make('note')->label(__('What changed and why'))->rows(2)->maxLength(500),
                    Textarea::make('override_reason')
                        ->label(__('The test questions block these changes. To publish anyway, write why'))
                        ->helperText(fn (): string => implode(' ', $this->gateLines()).' '.__('Your reason is saved with the release.'))
                        ->rows(2)
                        ->minLength(10)
                        ->maxLength(500)
                        ->required()
                        ->visible(fn (): bool => $this->gateBlocks()),
                ])
                ->action(function (array $data): void {
                    $this->publish($data['note'] ?? null, $data['override_reason'] ?? null);
                }),

            Action::make('rollback')
                ->label(__('Undo release'))
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->color('danger')
                ->visible(fn (): bool => WorkspaceScope::canPublish($this->bot()->workspace_id) && $this->earlierReleases() !== [])
                ->modalHeading(__('Return to an earlier release?'))
                ->modalDescription(__('The bot goes back to the instructions and knowledge of that release. Your drafts are kept, so you can correct them and publish again.'))
                ->modalSubmitActionLabel(__('Undo release'))
                ->schema([
                    Select::make('release_id')
                        ->label(__('Return to'))
                        ->options(fn (): array => $this->earlierReleases())
                        ->default(fn (): ?int => array_key_first($this->earlierReleases()))
                        ->required(),
                    Textarea::make('note')->label(__('Why'))->rows(2)->maxLength(500),
                ])
                ->action(function (array $data): void {
                    $this->rollback((int) $data['release_id'], $data['note'] ?? null);
                }),

            Action::make('settings')
                ->label(__('Settings'))
                ->color('gray')
                ->url(fn (): string => BotResource::getUrl('edit', ['record' => $this->getRecord()])),
        ];
    }

    private function runCheck(): void
    {
        abort_unless(WorkspaceScope::canTeach($this->bot()->workspace_id), 403);

        // The check must judge what is on the screen.
        $this->save(shouldRedirect: false, shouldSendSavedNotification: false);

        try {
            $run = app(EvalRunner::class)->start($this->bot(), WorkspaceScope::user());
        } catch (NoEvalCases) {
            Notification::make()->warning()->title(__('This bot has no test questions yet. Add them under "Test questions".'))->send();

            return;
        }

        RunEvalStep::dispatch($run->id);

        $this->redirect(EvalRunResource::getUrl('view', ['record' => $run]));
    }

    private function publish(?string $note, ?string $overrideReason = null): void
    {
        abort_unless(WorkspaceScope::canPublish($this->bot()->workspace_id), 403);

        // What is on the screen is what goes live.
        $this->save(shouldRedirect: false, shouldSendSavedNotification: false);

        try {
            $release = app(ReleaseManager::class)->publish($this->bot(), WorkspaceScope::user(), $note, $this->seenReleaseId, $overrideReason);
        } catch (NothingToPublish|ReleaseConflict $exception) {
            Notification::make()->warning()->title(__($exception->getMessage()))->send();

            return;
        } catch (PublishBlocked $exception) {
            Notification::make()
                ->danger()
                ->title(__('Not published: the test questions block these changes.'))
                ->body(implode(' ', $exception->decision->reasons))
                ->persistent()
                ->send();

            return;
        }

        $this->afterRelease(__('Release :number is live.', ['number' => $release->number]));
    }

    private function rollback(int $releaseId, ?string $note): void
    {
        abort_unless(WorkspaceScope::canPublish($this->bot()->workspace_id), 403);

        $target = $this->bot()->releases()->whereKey($releaseId)->first();

        try {
            $release = app(ReleaseManager::class)->rollback($this->bot(), $target, WorkspaceScope::user(), $note, $this->seenReleaseId);
        } catch (NothingToRollBack|ReleaseConflict $exception) {
            Notification::make()->warning()->title(__($exception->getMessage()))->send();

            return;
        }

        $this->afterRelease(__('The bot is back at release :number. Your drafts were kept.', ['number' => (string) $release->restoredRelease?->number]));
    }

    private function afterRelease(string $message): void
    {
        $this->record = $this->bot()->fresh();
        $this->seenReleaseId = (int) $this->record->current_release_id;
        $this->fillForm();

        Notification::make()->success()->title($message)->send();
    }

    /**
     * @return list<string>
     */
    private function pendingLines(): array
    {
        $changes = app(ReleaseManager::class)->changes($this->bot());
        $lines = [];

        if ($changes->prompt !== null) {
            $lines[] = __('Instructions: the saved draft differs from the live version');
        }

        foreach ($changes->toPublish as $document) {
            $lines[] = __('Knowledge, new or changed:').' '.$document->title;
        }

        foreach ($changes->toArchive as $document) {
            $lines[] = __('Knowledge, to be removed from search:').' '.$document->title;
        }

        return $lines;
    }

    private function gateBlocks(): bool
    {
        return ! app(ReleaseManager::class)->gate($this->bot())->allowed;
    }

    /**
     * What the test questions say about the saved draft.
     *
     * @return list<string>
     */
    private function gateLines(): array
    {
        $decision = app(ReleaseManager::class)->gate($this->bot());

        if (! $decision->allowed) {
            return $decision->reasons;
        }

        return [$decision->run === null
            ? __('This bot has no test questions, so nothing checks the changes before they go live.')
            : __('Check #:id passed: the changes may go live.', ['id' => $decision->run->id])];
    }

    /**
     * @return list<string>
     */
    private function releaseLines(): array
    {
        return $this->bot()->releases()
            ->with(['publisher:id,name', 'restoredRelease:id,number'])
            ->orderByDesc('number')
            ->limit(20)
            ->get()
            ->map(fn (BotRelease $release): string => $this->describe($release).($release->id === $this->bot()->current_release_id ? ' — '.__('live now') : ''))
            ->all();
    }

    /**
     * Releases the bot can return to: id => label.
     *
     * @return array<int, string>
     */
    private function earlierReleases(): array
    {
        return $this->bot()->releases()
            ->with(['publisher:id,name', 'restoredRelease:id,number'])
            ->where('id', '!=', (int) $this->bot()->current_release_id)
            ->orderByDesc('number')
            ->limit(20)
            ->get()
            ->mapWithKeys(fn (BotRelease $release): array => [$release->id => $this->describe($release)])
            ->all();
    }

    private function describe(BotRelease $release): string
    {
        $text = __('Release :number', ['number' => $release->number]).' · '.$release->created_at?->timezone((string) config('bots.timezone'))->format('Y-m-d H:i');

        if ($release->restoredRelease !== null) {
            $text .= ' · '.__('return to release :number', ['number' => $release->restoredRelease->number]);
        }

        if ($release->publisher !== null) {
            $text .= ' · '.$release->publisher->name;
        }

        if (filled($release->gate_override)) {
            $text .= ' · '.__('published against the test questions:').' '.$release->gate_override;
        }

        return $text.(filled($release->note) ? ' · '.$release->note : '');
    }

    private function bot(): Bot
    {
        /** @var Bot */
        return $this->getRecord();
    }
}
