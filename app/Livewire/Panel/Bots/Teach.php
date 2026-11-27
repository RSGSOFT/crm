<?php

declare(strict_types=1);

namespace App\Livewire\Panel\Bots;

use App\Evals\EvalRunner;
use App\Evals\Exceptions\NoEvalCases;
use App\Jobs\RunEvalStep;
use App\Models\Bot;
use App\Models\BotRelease;
use App\Panel\BotScreens;
use App\Panel\WorkspaceScope;
use App\Releases\Exceptions\NothingToPublish;
use App\Releases\Exceptions\NothingToRollBack;
use App\Releases\Exceptions\PublishBlocked;
use App\Releases\Exceptions\ReleaseConflict;
use App\Releases\ReleaseManager;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Where a bot is taught: its draft prompt is edited here, and the draft
 * together with the edited knowledge is made live as one release, or undone.
 *
 * Saving changes only the draft. The live bot changes only on "Make live".
 */
#[Layout('layouts.panel')]
class Teach extends Component
{
    #[Locked]
    public int $botId;

    /** The release that was live when this page was opened; publishing is refused if it changed since. */
    #[Locked]
    public int $seenReleaseId = 0;

    public string $systemPrompt = '';

    /** @var list<array{user: string, assistant: string}> */
    public array $examples = [];

    /** "What changed and why", saved with the release. */
    public string $note = '';

    /** Why the changes go live although the test questions block them. */
    public string $overrideReason = '';

    /** The earlier release to return to. */
    public string $rollbackTo = '';

    public string $rollbackNote = '';

    /** @var array{kind: string, text: string, reasons: list<string>}|null */
    public ?array $notice = null;

    public function mount(string $bot): void
    {
        $record = BotScreens::bot($bot, teach: true, column: 'uuid');

        $this->botId = $record->id;
        $this->seenReleaseId = (int) $record->current_release_id;
        $this->fillDraft($record);
    }

    public function addExample(): void
    {
        $this->bot();

        if (count($this->examples) < (int) config('bots.teaching.max_examples')) {
            $this->examples[] = ['user' => '', 'assistant' => ''];
        }
    }

    public function removeExample(int $index): void
    {
        $this->bot();

        unset($this->examples[$index]);
        $this->examples = array_values($this->examples);
        $this->resetErrorBag();
    }

    public function save(): void
    {
        $this->saveDraft($this->bot());
        $this->say('success', __('Draft saved. The live bot has not changed.'));
    }

    /**
     * Starts a check of the test questions on the live bot and on the draft.
     */
    public function runCheck(): void
    {
        $bot = $this->bot();

        // The check must judge what is on the screen.
        $this->saveDraft($bot);

        try {
            $run = app(EvalRunner::class)->start($bot, WorkspaceScope::user());
        } catch (NoEvalCases) {
            $this->say('warning', __('This bot has no test questions yet. Add them under "Test questions".'));

            return;
        }

        RunEvalStep::dispatch($run->id);

        $this->redirectRoute('panel.checks.show', ['check' => $run->id]);
    }

    /**
     * Makes the draft instructions and every edited knowledge document live as one release.
     */
    public function publish(): void
    {
        $bot = $this->bot();

        abort_unless(WorkspaceScope::canPublish($bot->workspace_id), 403);

        $this->notice = null;
        $this->note = trim($this->note);
        $this->overrideReason = trim($this->overrideReason);

        // What is on the screen is what goes live.
        $this->saveDraft($bot);

        $manager = app(ReleaseManager::class);
        $blocked = ! $manager->gate($bot)->allowed;

        $this->validate([
            'note' => ['nullable', 'string', 'max:500'],
            // Asked only when the test questions block the changes.
            'overrideReason' => $blocked ? ['required', 'string', 'min:10', 'max:500'] : ['nullable'],
        ], [
            'note.max' => __('At most :max characters.'),
            'overrideReason.max' => __('At most :max characters.'),
            'overrideReason.required' => __('The test questions block these changes. To publish anyway, write why'),
            'overrideReason.min' => __('Write the reason in at least :min characters.'),
        ]);

        try {
            $release = $manager->publish(
                $bot,
                WorkspaceScope::user(),
                $this->note === '' ? null : $this->note,
                $this->seenReleaseId,
                $blocked ? $this->overrideReason : null,
            );
        } catch (NothingToPublish|ReleaseConflict $exception) {
            $this->say('warning', __($exception->getMessage()));

            return;
        } catch (PublishBlocked $exception) {
            $this->say('danger', __('Not published: the test questions block these changes.'), $exception->decision->reasons);

            return;
        }

        $this->afterRelease(__('Release :number is live.', ['number' => $release->number]));
    }

    /**
     * Returns the bot to the instructions and the knowledge of an earlier release.
     */
    public function rollback(): void
    {
        $bot = $this->bot();

        abort_unless(WorkspaceScope::canPublish($bot->workspace_id), 403);

        $this->notice = null;
        $this->rollbackNote = trim($this->rollbackNote);

        $this->validate([
            'rollbackTo' => ['required', 'integer'],
            'rollbackNote' => ['nullable', 'string', 'max:500'],
        ], [
            'rollbackTo.*' => __('Choose the release to return to.'),
            'rollbackNote.max' => __('At most :max characters.'),
        ]);

        // A release of another bot does not exist here: the manager then answers "nothing to return to".
        $target = $bot->releases()->whereKey((int) $this->rollbackTo)->first();

        abort_if($target === null, 404);

        try {
            $release = app(ReleaseManager::class)->rollback(
                $bot,
                $target,
                WorkspaceScope::user(),
                $this->rollbackNote === '' ? null : $this->rollbackNote,
                $this->seenReleaseId,
            );
        } catch (NothingToRollBack|ReleaseConflict $exception) {
            $this->say('warning', __($exception->getMessage()));

            return;
        }

        $this->afterRelease(__('The bot is back at release :number. Your drafts were kept.', ['number' => (string) $release->restoredRelease?->number]));
    }

    public function render(): View
    {
        $bot = $this->bot();
        $manager = app(ReleaseManager::class);
        $decision = $manager->gate($bot);
        $earlier = $this->earlierReleases($bot);

        if (! array_key_exists((int) $this->rollbackTo, $earlier)) {
            $this->rollbackTo = (string) (array_key_first($earlier) ?? '');
        }

        return view('livewire.panel.bots.teach', [
            'bot' => $bot,
            'pending' => $this->pendingLines($bot),
            'gateBlocks' => ! $decision->allowed,
            'gateLines' => $decision->allowed
                ? [$decision->run === null
                    ? __('This bot has no test questions, so nothing checks the changes before they go live.')
                    : __('Check #:id passed: the changes may go live.', ['id' => $decision->run->id])]
                : $decision->reasons,
            'releases' => $this->releases($bot)->limit(20)->get(),
            'earlier' => $earlier,
            'canPublish' => WorkspaceScope::canPublish($bot->workspace_id),
            'maxExamples' => (int) config('bots.teaching.max_examples'),
            'timezone' => (string) config('bots.timezone'),
        ])->title(__('Teach'));
    }

    /**
     * Writes what is on the screen into the draft prompt. The live bot is not touched.
     */
    private function saveDraft(Bot $bot): void
    {
        $this->systemPrompt = trim($this->systemPrompt);
        $this->examples = array_values(array_map(fn (mixed $row): array => [
            'user' => is_array($row) && is_scalar($row['user'] ?? null) ? trim((string) $row['user']) : '',
            'assistant' => is_array($row) && is_scalar($row['assistant'] ?? null) ? trim((string) $row['assistant']) : '',
        ], $this->examples));

        $this->validate([
            'systemPrompt' => ['required', 'string', 'max:60000'],
            'examples' => ['array', 'max:'.(int) config('bots.teaching.max_examples')],
            'examples.*.user' => ['required', 'string', 'max:1000'],
            'examples.*.assistant' => ['required', 'string', 'max:2000'],
        ], [
            'required' => __('This field is required.'),
            'max' => __('At most :max characters.'),
            'examples.max' => __('Too many examples.'),
        ]);

        app(ReleaseManager::class)->draft($bot, WorkspaceScope::user())->update([
            'system_prompt' => $this->systemPrompt,
            'examples' => $this->examples,
        ]);
    }

    private function fillDraft(Bot $bot): void
    {
        $draft = app(ReleaseManager::class)->draft($bot, WorkspaceScope::user());

        $this->systemPrompt = (string) $draft->system_prompt;
        $this->examples = array_values(array_map(fn (mixed $row): array => [
            'user' => (string) (is_array($row) ? ($row['user'] ?? '') : ''),
            'assistant' => (string) (is_array($row) ? ($row['assistant'] ?? '') : ''),
        ], $draft->examples ?? []));
    }

    private function afterRelease(string $message): void
    {
        $bot = $this->bot();

        $this->seenReleaseId = (int) $bot->current_release_id;
        $this->fillDraft($bot);
        $this->reset('note', 'overrideReason', 'rollbackTo', 'rollbackNote');
        $this->say('success', $message);
    }

    /**
     * @return list<string>
     */
    private function pendingLines(Bot $bot): array
    {
        $changes = app(ReleaseManager::class)->changes($bot);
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

    /**
     * @return HasMany<BotRelease, Bot>
     */
    private function releases(Bot $bot): HasMany
    {
        return $bot->releases()->with(['publisher:id,name', 'restoredRelease:id,number'])->orderByDesc('number');
    }

    /**
     * Releases the bot can return to: id => label.
     *
     * @return array<int, string>
     */
    private function earlierReleases(Bot $bot): array
    {
        /** @var Collection<int, BotRelease> $releases */
        $releases = $this->releases($bot)->where('id', '!=', (int) $bot->current_release_id)->limit(20)->get();

        return $releases->mapWithKeys(fn (BotRelease $release): array => [$release->id => $this->describe($release)])->all();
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

    /**
     * @param  list<string>  $reasons
     */
    private function say(string $kind, string $text, array $reasons = []): void
    {
        $this->notice = ['kind' => $kind, 'text' => $text, 'reasons' => array_values($reasons)];
    }

    /**
     * The bot being taught, only for those who may teach it.
     */
    private function bot(): Bot
    {
        return BotScreens::bot($this->botId, teach: true);
    }
}
