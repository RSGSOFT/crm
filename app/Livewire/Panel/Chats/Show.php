<?php

declare(strict_types=1);

namespace App\Livewire\Panel\Chats;

use App\Enums\ConversationSource;
use App\Models\Conversation;
use App\Panel\WorkspaceScope;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * One conversation: everything written in a chat, newest at the bottom, with
 * the Telegram id of every sender and the ticket each message belongs to.
 */
#[Layout('layouts.panel')]
class Show extends Component
{
    private const int STEP = 200;

    #[Locked]
    public int $chatId;

    public int $limit = self::STEP;

    public function mount(int $chat): void
    {
        $this->chatId = $chat;
        $this->chat();
    }

    public function older(): void
    {
        $this->limit += self::STEP;
    }

    public function render(): View
    {
        $chat = $this->chat();
        $total = $chat->messages()->count();

        return view('livewire.panel.chats.show', [
            'chat' => $chat,
            'messages' => $chat->messages()->with(['contact', 'case:id,uuid'])->orderByDesc('id')->limit($this->limit)->get()->reverse()->values(),
            'hasOlder' => $total > $this->limit,
            'total' => $total,
            'timezone' => (string) config('bots.timezone'),
        ])->title(__('Conversation'));
    }

    /**
     * A real chat of a workspace the person belongs to; anything else does not exist for them.
     */
    private function chat(): Conversation
    {
        return WorkspaceScope::apply(Conversation::query())
            ->where('source', ConversationSource::Live)
            ->with(['contact', 'company', 'location', 'tags', 'bot'])
            ->findOrFail($this->chatId);
    }
}
