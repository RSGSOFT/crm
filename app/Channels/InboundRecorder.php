<?php

declare(strict_types=1);

namespace App\Channels;

use App\Channels\Data\IncomingMessage;
use App\Enums\ChatType;
use App\Enums\ConversationStatus;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Models\Bot;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Support\Facades\DB;

/**
 * Saves an incoming message before any LLM work starts.
 */
final class InboundRecorder
{
    /**
     * @return Message|null null when this update was already processed
     */
    public function record(Bot $bot, IncomingMessage $incoming): ?Message
    {
        return DB::transaction(function () use ($bot, $incoming): ?Message {
            if (! $this->claim($bot, $incoming->updateId)) {
                return null;
            }

            $contact = $this->contact($bot, $incoming);
            $conversation = $this->conversation($bot, $incoming, $contact);

            $shouldAnswer = $incoming->addressedToBot && $conversation->status === ConversationStatus::Bot;

            return Message::create([
                'workspace_id' => $bot->workspace_id,
                'bot_id' => $bot->id,
                'conversation_id' => $conversation->id,
                'contact_id' => $contact->id,
                'role' => MessageRole::User,
                'content' => $this->content($incoming),
                'external_message_id' => $incoming->messageId,
                'status' => $shouldAnswer ? MessageStatus::Pending : MessageStatus::Skipped,
            ]);
        });
    }

    /**
     * Marks an update as seen. False when the channel has delivered it before.
     */
    public function claim(Bot $bot, int $updateId): bool
    {
        return DB::table('processed_updates')->insertOrIgnore([
            'workspace_id' => $bot->workspace_id,
            'bot_id' => $bot->id,
            'update_id' => $updateId,
            'created_at' => now(),
        ]) === 1;
    }

    /**
     * Text first, then one block per photo. A photo is stored as the channel's
     * file id; it is downloaded only when the model is about to look at it.
     *
     * @return list<array<string, mixed>>
     */
    private function content(IncomingMessage $incoming): array
    {
        $content = $incoming->text === '' ? [] : Message::textContent($incoming->text);

        foreach ($incoming->attachments as $attachment) {
            $content[] = [
                'type' => $attachment->type,
                'file_id' => $attachment->fileId,
                'unique_id' => $attachment->uniqueId,
                'size' => $attachment->size,
            ] + ($attachment->duration === null ? [] : ['duration' => $attachment->duration])
                + ($attachment->name === null ? [] : ['name' => $attachment->name])
                + ($attachment->mime === null ? [] : ['mime' => $attachment->mime]);
        }

        return $content;
    }

    private function contact(Bot $bot, IncomingMessage $incoming): Contact
    {
        return Contact::updateOrCreate(
            ['bot_id' => $bot->id, 'external_id' => $incoming->sender->externalId],
            [
                'workspace_id' => $bot->workspace_id,
                'username' => $incoming->sender->username,
                'first_name' => $incoming->sender->firstName,
                'last_name' => $incoming->sender->lastName,
                'language_code' => $incoming->sender->languageCode,
            ],
        );
    }

    private function conversation(Bot $bot, IncomingMessage $incoming, Contact $contact): Conversation
    {
        $conversation = Conversation::firstOrNew(['bot_id' => $bot->id, 'external_chat_id' => $incoming->chatId]);

        if (! $conversation->exists) {
            $conversation->workspace_id = $bot->workspace_id;
            $conversation->status = ConversationStatus::Bot;
        }

        if ($conversation->status === ConversationStatus::Closed) {
            $conversation->status = ConversationStatus::Bot;
        }

        $conversation->chat_type = $incoming->chatType;
        $conversation->title = $incoming->chatTitle;
        $conversation->contact_id = $incoming->chatType === ChatType::Private ? $contact->id : null;
        $conversation->last_message_at = now();
        $conversation->save();

        return $conversation;
    }
}
