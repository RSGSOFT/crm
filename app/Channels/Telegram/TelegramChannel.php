<?php

declare(strict_types=1);

namespace App\Channels\Telegram;

use App\Channels\Channel;
use App\Channels\Data\ActionReply;
use App\Channels\Data\DownloadedFile;
use App\Channels\Data\IncomingAction;
use App\Channels\Data\IncomingAttachment;
use App\Channels\Data\IncomingMessage;
use App\Channels\Data\IncomingSender;
use App\Channels\Data\OutgoingButton;
use App\Channels\Data\OutgoingFile;
use App\Channels\Data\OutgoingMessage;
use App\Channels\Data\SentMessage;
use App\Channels\Exceptions\ChannelException;
use App\Enums\ChatType;
use App\Enums\GroupReplyMode;
use App\Models\Bot;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

final class TelegramChannel implements Channel
{
    public const string SECRET_HEADER = 'X-Telegram-Bot-Api-Secret-Token';

    private const int MAX_MESSAGE_LENGTH = 4000;

    private const int MAX_CAPTION_LENGTH = 1000;

    public function parseUpdate(Bot $bot, array $payload): ?IncomingMessage
    {
        $message = $payload['message'] ?? null;

        if (! is_array($message) || ! isset($payload['update_id'], $message['chat']['id'], $message['from']['id'])) {
            return null;
        }

        if ((bool) ($message['from']['is_bot'] ?? false)) {
            return null;
        }

        $text = trim((string) ($message['text'] ?? $message['caption'] ?? ''));
        $attachments = $this->attachments($message);

        if ($text === '' && $attachments === []) {
            return null;
        }

        $chatType = ChatType::fromTelegram((string) ($message['chat']['type'] ?? 'private'));

        return new IncomingMessage(
            updateId: (int) $payload['update_id'],
            chatId: (string) $message['chat']['id'],
            chatType: $chatType,
            chatTitle: $message['chat']['title'] ?? null,
            messageId: (string) $message['message_id'],
            text: $text,
            sender: new IncomingSender(
                externalId: (string) $message['from']['id'],
                username: $message['from']['username'] ?? null,
                firstName: $message['from']['first_name'] ?? null,
                lastName: $message['from']['last_name'] ?? null,
                languageCode: $message['from']['language_code'] ?? null,
            ),
            addressedToBot: $chatType === ChatType::Private || $this->isAddressedToBot($bot, $message, $text),
            attachments: $attachments,
            replyToMessageId: isset($message['reply_to_message']['message_id']) ? (string) $message['reply_to_message']['message_id'] : null,
        );
    }

    public function send(Bot $bot, OutgoingMessage $message): SentMessage
    {
        if ($message->file !== null) {
            return $this->sendDocument($bot, $message, $message->file);
        }

        $lastMessageId = '';

        $parts = $this->split($message->text);

        foreach ($parts as $index => $part) {
            $params = ['chat_id' => $message->chatId, 'text' => $part];

            if ($index === 0 && $message->replyToMessageId !== null) {
                $params['reply_parameters'] = [
                    'message_id' => (int) $message->replyToMessageId,
                    'allow_sending_without_reply' => true,
                ];
            }

            if ($message->buttons !== [] && $index === array_key_last($parts)) {
                $params['reply_markup'] = ['inline_keyboard' => [array_map(
                    static fn (OutgoingButton $button): array => ['text' => $button->text, 'callback_data' => $button->data],
                    $message->buttons,
                )]];
            }

            $lastMessageId = (string) ($this->call($bot->token, 'sendMessage', $params)['message_id'] ?? '');
        }

        return new SentMessage($lastMessageId);
    }

    public function parseAction(Bot $bot, array $payload): ?IncomingAction
    {
        $query = $payload['callback_query'] ?? null;

        if (! is_array($query) || ! isset($payload['update_id'], $query['id'], $query['from']['id'], $query['message']['chat']['id'], $query['data'])) {
            return null;
        }

        return new IncomingAction(
            updateId: (int) $payload['update_id'],
            actionId: (string) $query['id'],
            chatId: (string) $query['message']['chat']['id'],
            messageId: (string) ($query['message']['message_id'] ?? ''),
            sender: new IncomingSender(
                externalId: (string) $query['from']['id'],
                username: $query['from']['username'] ?? null,
                firstName: $query['from']['first_name'] ?? null,
                lastName: $query['from']['last_name'] ?? null,
                languageCode: $query['from']['language_code'] ?? null,
            ),
            data: (string) $query['data'],
        );
    }

    public function acknowledgeAction(Bot $bot, IncomingAction $action, ActionReply $reply): void
    {
        try {
            $this->call($bot->token, 'answerCallbackQuery', ['callback_query_id' => $action->actionId, 'text' => $reply->notice]);

            if ($reply->newText !== null && $action->messageId !== '') {
                // Replacing the text also removes the buttons, so the answer cannot be pressed twice.
                $this->call($bot->token, 'editMessageText', [
                    'chat_id' => $action->chatId,
                    'message_id' => (int) $action->messageId,
                    'text' => $reply->newText,
                ]);
            }
        } catch (Throwable) {
            // The action itself is already done; only its confirmation on the screen is lost.
        }
    }

    public function forward(Bot $bot, string $fromChatId, string $messageId, string $toChatId): void
    {
        $this->call($bot->token, 'forwardMessage', ['chat_id' => $toChatId, 'from_chat_id' => $fromChatId, 'message_id' => (int) $messageId]);
    }

    public function delete(Bot $bot, string $chatId, string $messageId): bool
    {
        try {
            $this->call($bot->token, 'deleteMessage', ['chat_id' => $chatId, 'message_id' => (int) $messageId]);

            return true;
        } catch (Throwable $exception) {
            Log::info('Telegram did not delete a message', ['chat' => $chatId, 'error' => $exception->getMessage()]);

            return false;
        }
    }

    public function sendTyping(Bot $bot, string $chatId): void
    {
        try {
            $this->call($bot->token, 'sendChatAction', ['chat_id' => $chatId, 'action' => 'typing']);
        } catch (Throwable) {
            // The typing indicator is cosmetic.
        }
    }

    public function downloadFile(Bot $bot, string $fileId): DownloadedFile
    {
        $file = $this->call($bot->token, 'getFile', ['file_id' => $fileId]);
        $path = (string) ($file['file_path'] ?? '');

        if ($path === '') {
            throw new ChannelException('Telegram getFile returned no file_path.');
        }

        try {
            $response = $this->http()->get($this->baseUrl().'/file/bot'.$bot->token.'/'.$path);
        } catch (ConnectionException $exception) {
            throw new ChannelException('Telegram file download failed: '.$exception->getMessage());
        }

        if (! $response->successful()) {
            throw new ChannelException('Telegram file download failed: HTTP '.$response->status());
        }

        return new DownloadedFile($response->body(), $path, isset($file['file_size']) ? (int) $file['file_size'] : null);
    }

    /**
     * @return array<string, mixed>
     *
     * @throws ChannelException
     */
    public function getMe(string $token): array
    {
        return $this->call($token, 'getMe');
    }

    /**
     * @throws ChannelException
     */
    public function setWebhook(Bot $bot, string $url): void
    {
        $this->call($bot->token, 'setWebhook', [
            'url' => $url,
            'secret_token' => $bot->webhook_secret,
            'allowed_updates' => ['message', 'callback_query'],
        ]);
    }

    /**
     * Where Telegram currently sends this bot's updates, and how delivery goes.
     *
     * @return array<string, mixed>
     *
     * @throws ChannelException
     */
    public function webhookInfo(Bot $bot): array
    {
        return $this->call($bot->token, 'getWebhookInfo');
    }

    /**
     * @throws ChannelException
     */
    public function deleteWebhook(Bot $bot): void
    {
        $this->call($bot->token, 'deleteWebhook');
    }

    /**
     * Sends a file Telegram already has, by its file id.
     *
     * @throws ChannelException
     */
    private function sendDocument(Bot $bot, OutgoingMessage $message, OutgoingFile $file): SentMessage
    {
        $params = ['chat_id' => $message->chatId, 'document' => $file->id];

        if ($message->text !== '') {
            $params['caption'] = mb_substr($message->text, 0, self::MAX_CAPTION_LENGTH);
        }

        $result = $this->call($bot->token, 'sendDocument', $params);

        return new SentMessage(
            (string) ($result['message_id'] ?? ''),
            isset($result['document']['file_id']) ? (string) $result['document']['file_id'] : null,
        );
    }

    /**
     * Photos and recordings (voice, video, audio) of a message. Telegram sends several sizes of
     * one photo; we keep the largest that the model is allowed to read.
     *
     * @param  array<string, mixed>  $message
     * @return list<IncomingAttachment>
     */
    private function attachments(array $message): array
    {
        return [...$this->photo($message), ...$this->voice($message), ...$this->document($message)];
    }

    /**
     * A file sent as a document. Only its id and name are kept; it is not downloaded.
     *
     * @param  array<string, mixed>  $message
     * @return list<IncomingAttachment>
     */
    private function document(array $message): array
    {
        $document = $message['document'] ?? null;

        if (! is_array($document) || ! isset($document['file_id'])) {
            return [];
        }

        return [new IncomingAttachment(
            type: IncomingAttachment::TYPE_DOCUMENT,
            fileId: (string) $document['file_id'],
            uniqueId: isset($document['file_unique_id']) ? (string) $document['file_unique_id'] : null,
            size: isset($document['file_size']) ? (int) $document['file_size'] : null,
            name: isset($document['file_name']) ? (string) $document['file_name'] : null,
            mime: isset($document['mime_type']) ? (string) $document['mime_type'] : null,
        )];
    }

    /**
     * @param  array<string, mixed>  $message
     * @return list<IncomingAttachment>
     */
    private function voice(array $message): array
    {
        // Anything with speech in it: a voice message, a round video note, a video, an audio file.
        // All of them are turned into text the same way; a video keeps its name so it is shown as one.
        $kinds = [
            'voice' => [null, null],
            'video_note' => ['video.mp4', 'video/mp4'],
            'video' => ['video.mp4', 'video/mp4'],
            'audio' => ['audio.mp3', 'audio/mpeg'],
        ];

        foreach ($kinds as $key => [$name, $mime]) {
            $recording = $message[$key] ?? null;

            if (! is_array($recording) || ! isset($recording['file_id'])) {
                continue;
            }

            return [new IncomingAttachment(
                type: IncomingAttachment::TYPE_VOICE,
                fileId: (string) $recording['file_id'],
                uniqueId: isset($recording['file_unique_id']) ? (string) $recording['file_unique_id'] : null,
                size: isset($recording['file_size']) ? (int) $recording['file_size'] : null,
                duration: isset($recording['duration']) ? (int) $recording['duration'] : null,
                name: $name === null ? null : (is_string($recording['file_name'] ?? null) ? $recording['file_name'] : $name),
                mime: $mime === null ? null : (is_string($recording['mime_type'] ?? null) ? $recording['mime_type'] : $mime),
            )];
        }

        return [];
    }

    /**
     * @param  array<string, mixed>  $message
     * @return list<IncomingAttachment>
     */
    private function photo(array $message): array
    {
        $sizes = $message['photo'] ?? null;

        if (! is_array($sizes) || $sizes === []) {
            return [];
        }

        $maxBytes = (int) config('bots.vision.max_bytes');
        $chosen = null;

        foreach ($sizes as $size) {
            if (! is_array($size) || ! isset($size['file_id'])) {
                continue;
            }

            if ($chosen === null || (int) ($size['file_size'] ?? 0) <= $maxBytes) {
                $chosen = $size;
            }
        }

        if ($chosen === null) {
            return [];
        }

        return [new IncomingAttachment(
            type: IncomingAttachment::TYPE_IMAGE,
            fileId: (string) $chosen['file_id'],
            uniqueId: isset($chosen['file_unique_id']) ? (string) $chosen['file_unique_id'] : null,
            size: isset($chosen['file_size']) ? (int) $chosen['file_size'] : null,
        )];
    }

    /**
     * @param  array<string, mixed>  $params
     * @param  array{0: string, 1: resource, 2: string}|null  $upload  field name, stream and file name of a file to upload
     * @return array<string, mixed>
     *
     * @throws ChannelException
     */
    private function call(string $token, string $method, array $params = [], ?array $upload = null): array
    {
        try {
            $url = $this->baseUrl().'/bot'.$token.'/'.$method;

            $response = $upload === null
                ? $this->http()->asJson()->post($url, $params)
                : $this->http()->attach($upload[0], $upload[1], $upload[2])->post($url, $params);
        } catch (ConnectionException $exception) {
            throw new ChannelException("Telegram {$method} failed: ".$exception->getMessage());
        }

        if (! $response->successful() || $response->json('ok') !== true) {
            throw new ChannelException(sprintf(
                'Telegram %s failed: HTTP %d %s',
                $method,
                $response->status(),
                (string) $response->json('description', ''),
            ));
        }

        $result = $response->json('result');

        return is_array($result) ? $result : [];
    }

    private function http(): PendingRequest
    {
        return Http::connectTimeout((int) config('bots.telegram.connect_timeout'))
            ->timeout((int) config('bots.telegram.timeout'));
    }

    private function baseUrl(): string
    {
        return rtrim((string) config('bots.telegram.base_url'), '/');
    }

    /**
     * @param  array<string, mixed>  $message
     */
    private function isAddressedToBot(Bot $bot, array $message, string $text): bool
    {
        if ($bot->groupReplyMode() === GroupReplyMode::Always) {
            return true;
        }

        $username = strtolower((string) $bot->username);

        if ($username === '') {
            return false;
        }

        if (strtolower((string) ($message['reply_to_message']['from']['username'] ?? '')) === $username) {
            return true;
        }

        return str_contains(strtolower($text), '@'.$username);
    }

    /**
     * @return list<string>
     */
    private function split(string $text): array
    {
        $parts = [];

        while (mb_strlen($text) > self::MAX_MESSAGE_LENGTH) {
            $chunk = mb_substr($text, 0, self::MAX_MESSAGE_LENGTH);
            $breakAt = mb_strrpos($chunk, "\n");

            if ($breakAt === false || $breakAt < self::MAX_MESSAGE_LENGTH / 2) {
                $breakAt = self::MAX_MESSAGE_LENGTH;
            }

            $parts[] = trim(mb_substr($text, 0, $breakAt));
            $text = trim(mb_substr($text, $breakAt));
        }

        if ($text !== '') {
            $parts[] = $text;
        }

        return $parts;
    }
}
