<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\ConversationStatus;
use App\Models\Conversation;
use Illuminate\Console\Command;

class BotsReturnConversation extends Command
{
    protected $signature = 'bots:return-conversation {conversation? : Conversation id; lists the handed-over conversations when omitted}';

    protected $description = 'Give a conversation that was handed to a person back to the bot';

    public function handle(): int
    {
        $id = $this->argument('conversation');

        if ($id === null) {
            $rows = Conversation::query()
                ->with(['bot:id,name', 'contact'])
                ->where('status', ConversationStatus::Human)
                ->orderByDesc('last_message_at')
                ->limit(50)
                ->get()
                ->map(fn (Conversation $conversation): array => [
                    $conversation->id,
                    $conversation->bot?->name,
                    $conversation->title ?: $conversation->contact?->displayName() ?: $conversation->external_chat_id,
                    (string) $conversation->last_message_at,
                ]);

            $this->table(['Id', 'Bot', 'Chat', 'Last message'], $rows->all());

            return self::SUCCESS;
        }

        $conversation = ctype_digit((string) $id) ? Conversation::find((int) $id) : null;

        if ($conversation === null) {
            $this->error("Conversation [{$id}] not found.");

            return self::FAILURE;
        }

        if ($conversation->status !== ConversationStatus::Human) {
            $this->line("Conversation #{$conversation->id} is not handed to a person (status: {$conversation->status->value}).");

            return self::SUCCESS;
        }

        $conversation->update(['status' => ConversationStatus::Bot]);
        $this->info("Conversation #{$conversation->id} is with the bot again. It answers from the next message.");

        return self::SUCCESS;
    }
}
