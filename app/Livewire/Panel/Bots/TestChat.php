<?php

declare(strict_types=1);

namespace App\Livewire\Panel\Bots;

use App\Enums\BotVariant;
use App\Enums\ConversationSource;
use App\Enums\MessageRole;
use App\Models\Bot;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\ToolCall;
use App\Panel\BotScreens;
use App\Panel\WorkspaceScope;
use App\Sandbox\SandboxChat;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Str;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * A chat with the bot inside the panel. Nothing goes to Telegram, and
 * actions (a request, a handoff, a file) are only shown, not really done.
 *
 * By default the draft answers, so an edit can be tried before it is made live.
 */
#[Layout('layouts.panel')]
class TestChat extends Component
{
    private const int MAX_LENGTH = 4000;

    #[Locked]
    public int $botId;

    public string $variant = BotVariant::Draft->value;

    public string $message = '';

    #[Locked]
    public ?int $conversationId = null;

    /** Why the bot did not answer the last message. */
    public ?string $failure = null;

    public function mount(string $bot): void
    {
        $this->botId = BotScreens::bot($bot, teach: true, column: 'uuid')->id;
    }

    public function send(SandboxChat $chat): void
    {
        $bot = $this->bot();
        $text = trim($this->message);

        $this->failure = null;
        $this->resetErrorBag('message');

        if ($text === '') {
            return;
        }

        if (mb_strlen($text) > self::MAX_LENGTH) {
            $this->addError('message', __('The message is too long (4000 characters at most).'));

            return;
        }

        if (function_exists('set_time_limit')) {
            @set_time_limit((int) config('bots.agent.lock_seconds'));
        }

        $conversation = $this->conversation($bot) ?? $chat->open(
            $bot,
            ConversationSource::Test,
            (WorkspaceScope::user()?->id ?? 0).':'.Str::uuid(),
        );
        $this->conversationId = $conversation->id;
        $this->message = '';

        $reply = $chat->ask($conversation, $text, $this->variant());

        if ($reply->failed()) {
            $this->failure = (string) $reply->error;
        }
    }

    public function restart(): void
    {
        $this->bot();

        $this->conversationId = null;
        $this->message = '';
        $this->failure = null;
    }

    public function updatedVariant(): void
    {
        $this->variant = $this->variant()->value;

        // An answer of the draft and an answer of the live bot must not share one conversation.
        $this->restart();
    }

    public function render(): View
    {
        $bot = $this->bot();

        return view('livewire.panel.bots.test-chat', [
            'bot' => $bot,
            'variants' => [
                BotVariant::Draft->value => __('Draft (what you are editing)'),
                BotVariant::Live->value => __('Live bot (what customers get)'),
            ],
            'transcript' => $this->transcript($bot),
        ])->title(__('Test chat'));
    }

    /**
     * The conversation as the page shows it.
     *
     * @return list<array{id: int, role: string, text: string, error: ?string, tools: list<array{name: string, input: string, output: string, sandbox: bool, error: bool}>}>
     */
    private function transcript(Bot $bot): array
    {
        $conversation = $this->conversation($bot);

        if ($conversation === null) {
            return [];
        }

        $messages = $conversation->messages()->orderBy('id')->get();
        $toolCalls = ToolCall::whereIn('message_id', $messages->modelKeys())->orderBy('id')->get()->groupBy('message_id');
        $lines = [];

        foreach ($messages as $message) {
            /** @var Message $message */
            $line = [
                'id' => (int) $message->id,
                'role' => $message->role === MessageRole::Assistant ? 'bot' : 'you',
                'text' => $message->displayText(),
                'error' => $message->role === MessageRole::User ? $message->error : null,
                'tools' => [],
            ];

            // What the bot did before it answered this message.
            foreach ($toolCalls->get($message->id, []) as $call) {
                $line['tools'][] = [
                    'name' => (string) $call->name,
                    'input' => (string) json_encode($call->input, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'output' => Str::limit((string) $call->output, 1500),
                    'sandbox' => (bool) $call->is_sandbox,
                    'error' => (bool) $call->is_error,
                ];
            }

            $lines[] = $line;
        }

        return $lines;
    }

    private function variant(): BotVariant
    {
        return BotVariant::tryFrom($this->variant) ?? BotVariant::Draft;
    }

    /**
     * Only a test conversation of this very bot.
     */
    private function conversation(Bot $bot): ?Conversation
    {
        if ($this->conversationId === null) {
            return null;
        }

        return $bot->conversations()
            ->whereKey($this->conversationId)
            ->where('source', ConversationSource::Test)
            ->first();
    }

    /**
     * The bot being tried, only for those who may teach it.
     */
    private function bot(): Bot
    {
        return BotScreens::bot($this->botId, teach: true);
    }
}
