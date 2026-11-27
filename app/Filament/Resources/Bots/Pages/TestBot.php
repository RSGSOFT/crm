<?php

declare(strict_types=1);

namespace App\Filament\Resources\Bots\Pages;

use App\Enums\BotVariant;
use App\Enums\ConversationSource;
use App\Enums\MessageRole;
use App\Filament\Resources\Bots\BotResource;
use App\Filament\Support\WorkspaceScope;
use App\Models\Bot;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\ToolCall;
use App\Sandbox\SandboxChat;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Concerns\InteractsWithRecord;
use Filament\Resources\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

/**
 * A chat with the bot inside the admin panel. Nothing goes to Telegram, and
 * actions (a request, a handoff, a file) are only shown, not really done.
 *
 * By default the draft answers, so an edit can be tried before it is made live.
 */
class TestBot extends Page
{
    use InteractsWithRecord;

    protected static string $resource = BotResource::class;

    protected string $view = 'filament.bots.test-bot';

    public string $variant = BotVariant::Draft->value;

    public string $message = '';

    #[Locked]
    public ?int $conversationId = null;

    public function mount(int|string $record): void
    {
        $this->record = $this->resolveRecord($record);

        abort_unless(BotResource::canEdit($this->bot()), 403);
    }

    public function getTitle(): string|Htmlable
    {
        return __('Test chat').': '.$this->bot()->name;
    }

    public function getBreadcrumb(): string
    {
        return __('Test chat');
    }

    public function send(SandboxChat $chat): void
    {
        abort_unless(BotResource::canEdit($this->bot()), 403);

        $text = trim($this->message);

        if ($text === '') {
            return;
        }

        if (mb_strlen($text) > 4000) {
            Notification::make()->warning()->title(__('The message is too long (4000 characters at most).'))->send();

            return;
        }

        if (function_exists('set_time_limit')) {
            @set_time_limit((int) config('bots.agent.lock_seconds'));
        }

        $conversation = $this->conversation() ?? $chat->open(
            $this->bot(),
            ConversationSource::Test,
            (WorkspaceScope::user()?->id ?? 0).':'.Str::uuid(),
        );
        $this->conversationId = $conversation->id;
        $this->message = '';

        $reply = $chat->ask($conversation, $text, $this->variant());

        if ($reply->failed()) {
            Notification::make()->danger()->title(__('The bot did not answer.'))->body($reply->error)->send();
        }
    }

    public function restart(): void
    {
        $this->conversationId = null;
        $this->message = '';
    }

    public function updatedVariant(): void
    {
        $this->variant = $this->variant()->value;

        // An answer of the draft and an answer of the live bot must not share one conversation.
        $this->restart();
    }

    /**
     * @return array<string, string>
     */
    public function variants(): array
    {
        return [
            BotVariant::Draft->value => __('Draft (what you are editing)'),
            BotVariant::Live->value => __('Live bot (what customers get)'),
        ];
    }

    /**
     * The conversation as the page shows it.
     *
     * @return list<array{role: string, text: string, error: ?string, tools: list<array{name: string, input: string, output: string, sandbox: bool, error: bool}>}>
     */
    public function transcript(): array
    {
        $conversation = $this->conversation();

        if ($conversation === null) {
            return [];
        }

        $messages = $conversation->messages()->orderBy('id')->get();
        $toolCalls = ToolCall::whereIn('message_id', $messages->modelKeys())->orderBy('id')->get()->groupBy('message_id');
        $lines = [];

        foreach ($messages as $message) {
            /** @var Message $message */
            $lines[] = [
                'role' => $message->role === MessageRole::Assistant ? 'bot' : 'you',
                'text' => $message->displayText(),
                'error' => $message->role === MessageRole::User ? $message->error : null,
                'tools' => [],
            ];

            // What the bot did before it answered this message.
            foreach ($toolCalls->get($message->id, []) as $call) {
                $lines[count($lines) - 1]['tools'][] = [
                    'name' => (string) $call->name,
                    'input' => (string) json_encode($call->input, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                    'output' => Str::limit((string) $call->output, 1500),
                    'sandbox' => (bool) $call->is_sandbox,
                    'error' => (bool) $call->is_error,
                ];
            }
        }

        return $lines;
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('teach')
                ->label(__('Back to Teach'))
                ->color('gray')
                ->url(fn (): string => BotResource::getUrl('teach', ['record' => $this->getRecord()])),
        ];
    }

    private function variant(): BotVariant
    {
        return BotVariant::tryFrom($this->variant) ?? BotVariant::Draft;
    }

    private function conversation(): ?Conversation
    {
        if ($this->conversationId === null) {
            return null;
        }

        return $this->bot()->conversations()
            ->whereKey($this->conversationId)
            ->where('source', ConversationSource::Test)
            ->first();
    }

    private function bot(): Bot
    {
        /** @var Bot */
        return $this->getRecord();
    }
}
