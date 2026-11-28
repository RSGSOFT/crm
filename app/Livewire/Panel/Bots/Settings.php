<?php

declare(strict_types=1);

namespace App\Livewire\Panel\Bots;

use App\Enums\BotMode;
use App\Enums\GroupReplyMode;
use App\Models\Bot;
use App\Panel\BotScreens;
use App\Tools\BotTool;
use App\Tools\ToolRegistry;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Settings of one bot. An empty field means "use the platform default", which
 * the database stores as null. The Telegram token and the webhook secret are
 * never shown or edited here.
 */
#[Layout('layouts.panel')]
class Settings extends Component
{
    #[Locked]
    public int $botId;

    public string $name = '';

    public bool $isActive = true;

    public string $model = '';

    public string $maxHistory = '';

    public string $groupReplyMode = '';

    /** "" (platform default), "1" (listen) or "0" (do not listen). */
    public string $listenVoice = '';

    /** @var list<string> */
    public array $enabledTools = [];

    public string $handoffChatId = '';

    /** answering or learning. */
    public string $mode = 'answering';

    public string $teachingChatId = '';

    public ?string $notice = null;

    public function mount(string $bot): void
    {
        $record = BotScreens::bot($bot, teach: true, column: 'uuid');

        $this->botId = $record->id;
        $this->name = (string) $record->name;
        $this->isActive = (bool) $record->is_active;
        $this->model = (string) $record->model;
        $this->maxHistory = (string) $record->max_history;
        $this->groupReplyMode = (string) $record->group_reply_mode?->value;
        $this->listenVoice = $record->listen_voice === null ? '' : (string) (int) $record->listen_voice;
        $this->enabledTools = $record->enabledToolNames();
        $this->handoffChatId = (string) $record->handoff_chat_id;
        $this->mode = $record->mode->value;
        $this->teachingChatId = (string) $record->teaching_chat_id;
    }

    public function save(): void
    {
        $bot = $this->bot();

        $this->notice = null;
        $this->name = trim($this->name);
        $this->model = trim($this->model);
        $this->maxHistory = trim($this->maxHistory);
        $this->handoffChatId = trim($this->handoffChatId);
        $this->teachingChatId = trim($this->teachingChatId);

        $this->validate([
            'name' => ['required', 'string', 'max:255'],
            'model' => ['nullable', 'string', 'max:64'],
            'maxHistory' => ['nullable', 'integer', 'min:2', 'max:100'],
            'groupReplyMode' => ['nullable', Rule::enum(GroupReplyMode::class)],
            'listenVoice' => ['nullable', Rule::in(['0', '1'])],
            'enabledTools' => ['array'],
            'enabledTools.*' => ['string', Rule::in(array_keys($this->tools()))],
            'handoffChatId' => ['nullable', 'string', 'max:64', 'regex:/^-?\d+$/'],
            'mode' => ['required', Rule::enum(BotMode::class)],
            'teachingChatId' => ['nullable', 'string', 'max:64', 'regex:/^-?\d+$/'],
        ], [
            'mode.*' => __('Choose one of the listed values.'),
            'teachingChatId.max' => __('At most :max characters.'),
            'teachingChatId.regex' => __('A number; negative for groups.'),
            'required' => __('This field is required.'),
            'name.max' => __('At most :max characters.'),
            'model.max' => __('At most :max characters.'),
            'handoffChatId.max' => __('At most :max characters.'),
            'maxHistory.*' => __('A whole number from 2 to 100.'),
            'handoffChatId.regex' => __('A number; negative for groups.'),
            'groupReplyMode.*' => __('Choose one of the listed values.'),
            'listenVoice.*' => __('Choose one of the listed values.'),
            'enabledTools.*' => __('Choose one of the listed values.'),
        ]);

        $tools = array_values(array_unique($this->enabledTools));
        sort($tools);

        // Empty fields mean "use the platform default", which the database stores as null.
        $bot->update([
            'name' => $this->name,
            'is_active' => $this->isActive,
            'model' => $this->model === '' ? null : $this->model,
            'max_history' => $this->maxHistory === '' ? null : (int) $this->maxHistory,
            'group_reply_mode' => $this->groupReplyMode === '' ? null : $this->groupReplyMode,
            'listen_voice' => $this->listenVoice === '' ? null : $this->listenVoice === '1',
            'enabled_tools' => $tools,
            'handoff_chat_id' => $this->handoffChatId === '' ? null : $this->handoffChatId,
            'mode' => $this->mode,
            'teaching_chat_id' => $this->teachingChatId === '' ? null : $this->teachingChatId,
        ]);

        $this->enabledTools = $tools;
        $this->notice = __('Saved');
    }

    public function render(): View
    {
        return view('livewire.panel.bots.settings', [
            'bot' => $this->bot(),
            'tools' => $this->tools(),
            'defaultModel' => (string) config('bots.llm.claude.default_model'),
            'defaultHistory' => (string) config('bots.memory.max_history'),
        ])->title(__('Settings'));
    }

    /**
     * Every tool of the platform: name => what it does (the text the model reads).
     *
     * @return array<string, string>
     */
    private function tools(): array
    {
        return collect(app(ToolRegistry::class)->all())
            ->mapWithKeys(fn (BotTool $tool): array => [$tool->name() => $tool->description()])
            ->all();
    }

    private function bot(): Bot
    {
        return BotScreens::bot($this->botId, teach: true);
    }
}
