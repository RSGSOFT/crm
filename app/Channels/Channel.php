<?php

declare(strict_types=1);

namespace App\Channels;

use App\Channels\Data\ActionReply;
use App\Channels\Data\DownloadedFile;
use App\Channels\Data\IncomingAction;
use App\Channels\Data\IncomingMessage;
use App\Channels\Data\OutgoingMessage;
use App\Channels\Data\SentMessage;
use App\Channels\Exceptions\ChannelException;
use App\Models\Bot;

interface Channel
{
    /**
     * Turn a raw webhook payload into a message, or null when the update is not a message we handle.
     *
     * @param  array<string, mixed>  $payload
     */
    public function parseUpdate(Bot $bot, array $payload): ?IncomingMessage;

    /**
     * Turn a raw webhook payload into a pressed button, or null when the update is not one.
     *
     * @param  array<string, mixed>  $payload
     */
    public function parseAction(Bot $bot, array $payload): ?IncomingAction;

    /**
     * Shows the result of a pressed button to the person. Best effort: must not throw.
     */
    public function acknowledgeAction(Bot $bot, IncomingAction $action, ActionReply $reply): void;

    /**
     * @throws ChannelException
     */
    public function send(Bot $bot, OutgoingMessage $message): SentMessage;

    /**
     * Passes a message of one chat on to another chat as it is (a recording, a photo), without downloading it.
     *
     * @throws ChannelException
     */
    public function forward(Bot $bot, string $fromChatId, string $messageId, string $toChatId): void;

    /**
     * Removes a message from a chat. Best effort: must not throw.
     * False when the channel refused (in a Telegram group the bot must be an administrator
     * allowed to delete messages, and the message must be younger than 48 hours).
     */
    public function delete(Bot $bot, string $chatId, string $messageId): bool;

    /**
     * Best effort: must not throw.
     */
    public function sendTyping(Bot $bot, string $chatId): void;

    /**
     * @throws ChannelException
     */
    public function downloadFile(Bot $bot, string $fileId): DownloadedFile;
}
