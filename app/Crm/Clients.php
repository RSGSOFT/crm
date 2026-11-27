<?php

declare(strict_types=1);

namespace App\Crm;

use App\Enums\ChatPurpose;
use App\Models\Bot;
use App\Models\Company;
use App\Models\Conversation;

/**
 * Clients that appear by themselves: the first message in a Telegram group
 * creates a client named after the group. An admin later fills in the rest,
 * or links the group to a client that already exists.
 */
final class Clients
{
    /**
     * Gives a group its client, creating one from the group's name when needed.
     * Our own operators' group is marked as such instead.
     */
    public function forGroup(Conversation $conversation): void
    {
        if (! $conversation->isGroup() || ! $conversation->isClientChat() || $conversation->company_id !== null) {
            return;
        }

        $operatorsChat = (string) Bot::whereKey($conversation->bot_id)->value('handoff_chat_id');

        if ($operatorsChat !== '' && $operatorsChat === (string) $conversation->external_chat_id) {
            $conversation->update(['purpose' => ChatPurpose::Operators]);

            return;
        }

        $name = trim((string) $conversation->title);

        if ($name === '') {
            return;
        }

        // Compared in PHP: database case folding of Cyrillic differs between MySQL and SQLite.
        $company = Company::where('workspace_id', $conversation->workspace_id)->get()
            ->first(fn (Company $company): bool => mb_strtolower((string) $company->name) === mb_strtolower($name))
            ?? Company::create(['workspace_id' => $conversation->workspace_id, 'name' => mb_substr($name, 0, 255), 'auto_created' => true]);

        $conversation->update(['company_id' => $company->id]);
    }

    /**
     * Deletes a client that was created from a group's name and is no longer used by anything.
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
