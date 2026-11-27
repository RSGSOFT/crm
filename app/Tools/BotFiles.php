<?php

declare(strict_types=1);

namespace App\Tools;

use App\Channels\ChannelManager;
use App\Channels\Data\OutgoingMessage;
use App\Channels\Exceptions\ChannelException;
use App\Enums\MessageStatus;
use App\Models\Bot;
use App\Models\File;
use App\Models\Message;
use Illuminate\Support\Facades\Log;

/**
 * The files a bot can send (price list, manual). Nothing is stored on the
 * server: our employee sends the file to the bot in a private chat with the
 * caption "/file Name", and only the channel's file id is kept.
 */
final class BotFiles
{
    public const COMMAND = '/file';

    public function __construct(private readonly ChannelManager $channels) {}

    /**
     * Registers the file when the message is such a command from our employee.
     *
     * @return bool true when the message was a file registration (it then needs no answer from the model)
     */
    public function register(Bot $bot, Message $message): bool
    {
        $document = $message->documentBlocks()[0] ?? null;
        $text = trim($message->text());
        $conversation = $message->conversation;

        if ($document === null || ! str_starts_with(mb_strtolower($text), self::COMMAND)
            || $conversation === null || $conversation->isGroup() || $conversation->isSandbox()
            || ! $message->contact?->isStaff()) {
            return false;
        }

        [$name, $description] = array_map('trim', explode('|', mb_substr($text, mb_strlen(self::COMMAND)), 2)) + ['', ''];

        if ($name === '') {
            $name = pathinfo((string) ($document['name'] ?? ''), PATHINFO_FILENAME);
        }

        $locale = $this->locale($message);

        if ($name === '') {
            $reply = __('Give the file a name: send it again with the caption "/file Name".', [], $locale);
        } else {
            // Compared in PHP: database case folding of Cyrillic differs between MySQL and SQLite.
            $file = File::where('bot_id', $bot->id)->get()->first(fn (File $file): bool => mb_strtolower((string) $file->name) === mb_strtolower($name))
                ?? new File(['workspace_id' => $bot->workspace_id, 'bot_id' => $bot->id, 'name' => $name]);

            $replaced = $file->exists;

            $file->fill([
                'telegram_file_id' => (string) $document['file_id'],
                'telegram_file_unique_id' => $document['unique_id'] ?? null,
                'mime' => $document['mime'] ?? null,
                'size' => $document['size'] ?? null,
            ]);

            if ($description !== '') {
                $file->description = $description;
            }

            $file->save();

            $reply = $replaced
                ? __('The file «:name» is replaced. The bot sends the new one from now on.', ['name' => $file->name], $locale)
                : __('The file «:name» is saved. The bot can now send it to clients.', ['name' => $file->name], $locale);
        }

        $message->update(['status' => MessageStatus::Skipped]);

        try {
            $this->channels->for($bot)->send($bot, new OutgoingMessage(
                chatId: (string) $conversation->external_chat_id,
                text: $reply,
                replyToMessageId: $message->external_message_id,
            ));
        } catch (ChannelException $exception) {
            Log::warning('Could not confirm a registered bot file', ['bot' => $bot->id, 'error' => $exception->getMessage()]);
        }

        return true;
    }

    private function locale(Message $message): string
    {
        $code = strtolower(substr((string) $message->contact?->language_code, 0, 2));

        return in_array($code, ['uz', 'ru', 'en'], true) ? $code : (string) config('app.locale');
    }
}
