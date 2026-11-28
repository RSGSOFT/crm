<?php

declare(strict_types=1);

namespace App\Crm;

use App\Enums\ChatPurpose;
use App\Models\Bot;
use App\Models\Company;
use App\Models\Conversation;

/**
 * Which chats are client chats, and the clients behind them. A new group waits
 * until an admin says what it is for; the admin also creates its client.
 */
final class Clients
{
    /**
     * Called for a chat that is about to be saved for the first time: a group
     * starts as "new", except the bot's own operators' and teaching groups.
     */
    public function sortNew(Conversation $conversation): void
    {
        if (! $conversation->isGroup() || $conversation->isSandbox()
            || $conversation->company_id !== null || array_key_exists('purpose', $conversation->getAttributes())) {
            return;
        }

        $bot = Bot::whereKey($conversation->bot_id)->first(['id', 'handoff_chat_id', 'teaching_chat_id']);
        $chatId = (string) $conversation->external_chat_id;

        // The groups named in the bot's settings are known at once; every other group waits for an admin.
        $conversation->purpose = match (true) {
            $chatId !== '' && $chatId === (string) $bot?->handoff_chat_id => ChatPurpose::Operators,
            $chatId !== '' && $chatId === (string) $bot?->teaching_chat_id => ChatPurpose::Teaching,
            default => ChatPurpose::New,
        };
    }

    /**
     * The client with this name, or a new one. Names are compared without regard to case.
     *
     * @return array{0: Company, 1: bool} the client and whether it was just created
     */
    public function findOrCreate(int $workspaceId, string $name): array
    {
        // Compared in PHP: database case folding of Cyrillic differs between MySQL and SQLite.
        $existing = Company::where('workspace_id', $workspaceId)->get()
            ->first(fn (Company $company): bool => mb_strtolower((string) $company->name) === mb_strtolower($name));

        if ($existing !== null) {
            return [$existing, false];
        }

        return [Company::create(['workspace_id' => $workspaceId, 'name' => $name]), true];
    }

    /**
     * Deletes a client that was created by itself from a group's name (older behaviour) and is no longer used by anything.
     */
    public function dropIfUnused(?Company $company): bool
    {
        if ($company === null || ! $company->auto_created || filled($company->inn) || filled($company->legal_name)
            || $company->conversations()->exists() || $company->tickets()->exists() || $company->locations()->exists()) {
            return false;
        }

        return (bool) $company->delete();
    }
}
