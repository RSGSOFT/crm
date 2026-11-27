<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Channels\ActionHandlers;
use App\Channels\InboundRecorder;
use App\Channels\Telegram\TelegramChannel;
use App\Enums\MessageStatus;
use App\Jobs\ProcessIncomingMessage;
use App\Jobs\TranscribeVoiceMessage;
use App\Models\Bot;
use App\Speech\VoiceListener;
use App\Tools\BotFiles;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class TelegramWebhookController extends Controller
{
    /**
     * Save the update and answer Telegram at once; the model is called after the response is sent.
     */
    public function __invoke(Request $request, Bot $bot, TelegramChannel $channel, InboundRecorder $recorder, VoiceListener $voices, ActionHandlers $actions, BotFiles $files): Response
    {
        abort_unless($bot->is_active && $bot->channel === 'telegram', 404);

        $secret = (string) $request->header(TelegramChannel::SECRET_HEADER, '');

        abort_unless(hash_equals((string) $bot->webhook_secret, $secret), 403);

        $payload = (array) $request->json()->all();
        $incoming = $channel->parseUpdate($bot, $payload);

        if ($incoming === null) {
            $action = $channel->parseAction($bot, $payload);

            // A pressed button: quick work with no model call, so it is done before answering Telegram.
            if ($action !== null && $recorder->claim($bot, $action->updateId)) {
                $reply = $actions->handle($bot, $action);

                if ($reply !== null) {
                    $channel->acknowledgeAction($bot, $action, $reply);
                }
            }

            return response()->noContent();
        }

        $message = $recorder->record($bot, $incoming);

        // Our employee adding a file for the bot: handled here, the model is not asked.
        if ($message !== null && $files->register($bot, $message)) {
            return response()->noContent();
        }

        if ($message?->status === MessageStatus::Pending) {
            ProcessIncomingMessage::dispatchAfterResponse($message->id);
        } elseif ($message !== null && $message->needsTranscript() && $voices->listensTo($message->conversation)) {
            // Group talk the bot does not answer is still heard, so the bot knows what was said.
            TranscribeVoiceMessage::dispatchAfterResponse($message->id);
        }

        return response()->noContent();
    }
}
