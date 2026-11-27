<?php

declare(strict_types=1);

namespace App\Livewire\Panel\Questions;

use App\Models\Bot;
use App\Models\EvalCase;
use App\Panel\BotScreens;
use App\Panel\WorkspaceScope;
use App\Tools\BotTool;
use App\Tools\ToolRegistry;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A new test question or an existing one. The bot and the workspace of a
 * question never move, and a question is never deleted, only switched off.
 */
#[Layout('layouts.panel')]
class Form extends Component
{
    /** Empty while a new question is being created. */
    #[Locked]
    public ?int $questionId = null;

    /** The bot of a new question. */
    public string $bot = '';

    public string $title = '';

    public string $question = '';

    public string $criteria = '';

    public string $expected = '';

    /** @var list<string> */
    public array $expectedTools = [];

    public bool $isCritical = false;

    public bool $isActive = true;

    public function mount(?int $record = null): void
    {
        BotScreens::authorize();

        if ($record === null) {
            $bots = BotScreens::teachable();

            abort_if($bots === [], 403);

            $this->bot = count($bots) === 1 ? (string) array_key_first($bots) : '';

            return;
        }

        $this->questionId = $record;
        $record = $this->record();

        $this->bot = (string) $record->bot_id;
        $this->title = (string) $record->title;
        $this->question = (string) $record->question;
        $this->criteria = (string) $record->criteria;
        $this->expected = (string) $record->expected;
        $this->expectedTools = $record->expectedToolNames();
        $this->isCritical = (bool) $record->is_critical;
        $this->isActive = (bool) $record->is_active;
    }

    public function save(): void
    {
        $record = $this->record();

        $this->title = trim($this->title);
        $this->question = trim($this->question);
        $this->criteria = trim($this->criteria);
        $this->expected = trim($this->expected);

        $this->validate([
            // The workspace comes from the chosen bot; a bot the person may not teach is refused even if its id is posted by hand.
            'bot' => $record === null ? ['required', Rule::in(array_map('strval', array_keys(BotScreens::teachable())))] : [],
            'title' => ['required', 'string', 'max:255'],
            'question' => ['required', 'string', 'max:4000'],
            'criteria' => ['required', 'string', 'max:4000'],
            'expected' => ['nullable', 'string', 'max:4000'],
            'expectedTools' => ['array'],
        ], [
            'required' => __('This field is required.'),
            'max' => __('At most :max characters.'),
            'bot.in' => __('Choose one of the listed values.'),
        ]);

        // Only tools the platform knows are kept, in the platform's order.
        $tools = array_values(array_intersect($this->tools(), array_filter($this->expectedTools, is_string(...))));

        $fields = [
            'title' => $this->title,
            'question' => $this->question,
            'criteria' => $this->criteria,
            'expected' => $this->expected === '' ? null : $this->expected,
            'expected_tools' => $tools === [] ? null : $tools,
            'is_critical' => $this->isCritical,
            'is_active' => $this->isActive,
        ];

        if ($record === null) {
            $bot = Bot::findOrFail((int) $this->bot);

            abort_unless(WorkspaceScope::canTeach($bot->workspace_id), 403);

            EvalCase::create($fields + [
                'workspace_id' => $bot->workspace_id,
                'bot_id' => $bot->id,
                'source' => 'manual',
                'created_by' => WorkspaceScope::user()?->id,
            ]);
        } else {
            $record->update($fields);
        }

        session()->flash('notice', __('Saved'));

        $this->redirectRoute('panel.questions.index');
    }

    public function render(): View
    {
        $record = $this->record();

        return view('livewire.panel.questions.form', [
            'record' => $record,
            'bots' => $record === null ? BotScreens::teachable() : [$record->bot_id => (string) $record->bot?->name],
            'tools' => $this->tools(),
        ])->title($record === null ? __('New test question') : __('Test questions'));
    }

    /**
     * Names of every tool of the platform.
     *
     * @return list<string>
     */
    private function tools(): array
    {
        return array_values(array_map(static fn (BotTool $tool): string => $tool->name(), app(ToolRegistry::class)->all()));
    }

    /**
     * The question being edited (none while creating), only for those who may teach its bot.
     */
    private function record(): ?EvalCase
    {
        BotScreens::authorize();

        if ($this->questionId === null) {
            abort_if(BotScreens::teachable() === [], 403);

            return null;
        }

        $record = WorkspaceScope::apply(EvalCase::query())->with('bot:id,name')->findOrFail($this->questionId);

        abort_unless(WorkspaceScope::canTeach($record->workspace_id), 403);

        return $record;
    }
}
