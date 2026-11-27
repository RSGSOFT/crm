<?php

declare(strict_types=1);

namespace App\Tools\Builtin;

use App\Channels\ChannelManager;
use App\Channels\Data\OutgoingMessage;
use App\Channels\Exceptions\ChannelException;
use App\Enums\ConversationStatus;
use App\Tools\BotTool;
use App\Tools\ToolContext;
use App\Tools\ToolResult;

/**
 * Passes the conversation to a person. The operators' chat is told first; only
 * when that message went out does the bot stop answering in the conversation.
 */
final class HandoffToHuman implements BotTool
{
    private const int MAX_TEXT_LENGTH = 600;

    public function __construct(private readonly ChannelManager $channels) {}

    public function name(): string
    {
        return 'handoff_to_human';
    }

    public function description(): string
    {
        return 'Pass this conversation to a human colleague. Call it when the person asks for a human, is upset or '
            .'complains, when the question needs a decision you cannot make (refund, discount, exception), or when '
            .'you could not find the answer after searching. After a successful call, tell the person briefly that '
            .'a colleague will answer here, and stop.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'reason' => [
                    'type' => 'string',
                    'description' => 'Why a person is needed, in one sentence.',
                ],
                'summary' => [
                    'type' => 'string',
                    'description' => 'What the person asked and what you already told them, so the colleague does not have to ask again.',
                ],
            ],
            'required' => ['reason'],
        ];
    }

    public function hasSideEffects(): bool
    {
        return true;
    }

    public function handle(array $input, ToolContext $context): ToolResult
    {
        $reason = is_string($input['reason'] ?? null) ? trim($input['reason']) : '';

        if ($reason === '') {
            return ToolResult::error('Say in "reason" why a person is needed.');
        }

        $operatorsChat = (string) $context->bot->handoff_chat_id;

        if ($operatorsChat === '') {
            return ToolResult::error('No operators chat is set up for this bot, so the conversation cannot be passed on. Tell the person you cannot connect a colleague here and give the contacts from your instructions, if there are any.');
        }

        $summary = is_string($input['summary'] ?? null) ? trim($input['summary']) : '';

        try {
            $this->channels->for($context->bot)->send($context->bot, new OutgoingMessage(
                chatId: $operatorsChat,
                text: $this->notice($context, $reason, $summary),
            ));
        } catch (ChannelException $exception) {
            report($exception);

            return ToolResult::error('The operators could not be notified, so the conversation was not passed on. Tell the person there is a technical problem and ask them to try again later.');
        }

        $context->conversation->update(['status' => ConversationStatus::Human]);

        return ToolResult::ok('The conversation is passed to a colleague. Tell the person briefly that a colleague will answer here.');
    }

    private function notice(ToolContext $context, string $reason, string $summary): string
    {
        $labels = (array) config('bots.tools.handoff_labels');
        $conversation = $context->conversation;
        $contact = $context->contact;

        $who = $conversation->isGroup()
            ? (string) ($conversation->title ?: $conversation->external_chat_id)
            : (string) $contact?->displayName();

        if ($contact !== null && filled($contact->username)) {
            $who .= ' (@'.$contact->username.')';
        }

        $lines = [
            ($labels['title'] ?? 'Handoff').' — '.$context->bot->name,
            ($labels['chat'] ?? 'Chat').': '.$who,
            ($labels['reason'] ?? 'Reason').': '.mb_substr($reason, 0, self::MAX_TEXT_LENGTH),
        ];

        if ($contact !== null && filled($contact->phone)) {
            $lines[] = ($labels['phone'] ?? 'Phone').': '.$contact->phone;
        }

        if ($summary !== '') {
            $lines[] = ($labels['summary'] ?? 'Summary').': '.mb_substr($summary, 0, self::MAX_TEXT_LENGTH);
        }

        return implode("\n", $lines);
    }
}
