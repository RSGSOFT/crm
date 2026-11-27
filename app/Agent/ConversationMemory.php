<?php

declare(strict_types=1);

namespace App\Agent;

use App\Channels\ChannelManager;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Llm\Data\LlmMessage;
use App\Llm\Data\LlmRequest;
use App\Llm\Data\SystemBlock;
use App\Llm\LlmManager;
use App\Models\Bot;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Support\Collection;
use Throwable;

/**
 * What the model sees of a conversation: the last N messages as plain text,
 * plus a running summary of everything older.
 *
 * Past turns are replayed as text only. Reasoning and tool blocks of earlier
 * turns are never sent again: the window slides, and the API rejects
 * reasoning blocks whose earlier history has changed.
 */
final class ConversationMemory
{
    private const int SUMMARY_SOURCE_LIMIT = 60;

    private const string SUMMARY_INSTRUCTIONS = <<<'TEXT'
        You keep a running summary of a customer conversation for a support assistant.
        You get the previous summary (may be empty) and the next part of the transcript.
        Write the updated summary: who the person is, what they asked for, what was agreed or promised,
        any names, numbers, order or model codes, and what is still open.
        Keep it under 150 words, in the language the person writes in. Output only the summary.
        TEXT;

    public function __construct(
        private readonly LlmManager $llm,
        private readonly ChannelManager $channels,
    ) {}

    public function history(Bot $bot, Conversation $conversation): ConversationHistory
    {
        $messages = $this->window($bot, $conversation);

        while ($messages->isNotEmpty() && $messages->first()->role === MessageRole::Assistant) {
            $messages->shift();
        }

        while ($messages->isNotEmpty() && $messages->last()->role === MessageRole::Assistant) {
            $messages->pop();
        }

        $history = [];
        $imagesLeft = (bool) config('bots.vision.enabled') ? (int) config('bots.vision.max_images') : 0;

        foreach ($messages as $message) {
            $text = $message->displayText();

            if ($text === '') {
                continue;
            }

            if ($message->role === MessageRole::Assistant) {
                $history[] = LlmMessage::assistant($text);

                continue;
            }

            $author = $conversation->isGroup() && $message->contact !== null
                ? '['.$message->contact->displayName().']: '
                : '';

            // Only photos of the messages being answered now are shown to the model; older ones stay "[photo]".
            $images = $this->isWaiting($message) ? $this->images($bot, $message, $imagesLeft) : [];

            $history[] = $images === []
                ? LlmMessage::user($author.$text)
                : LlmMessage::user([['type' => 'text', 'text' => $author.$text], ...$images]);
        }

        return new ConversationHistory($history, $messages->last()?->id);
    }

    private function isWaiting(Message $message): bool
    {
        return in_array($message->status, [MessageStatus::Pending, MessageStatus::Processing], true);
    }

    /**
     * Downloads the photos of a message as image blocks for the model.
     * A photo that cannot be loaded is left out; its "[photo]" mark stays in the text.
     *
     * @return list<array<string, mixed>>
     */
    private function images(Bot $bot, Message $message, int &$imagesLeft): array
    {
        $blocks = [];
        $maxBytes = (int) config('bots.vision.max_bytes');

        foreach ($message->imageBlocks() as $image) {
            if ($imagesLeft <= 0) {
                break;
            }

            if ((int) ($image['size'] ?? 0) > $maxBytes) {
                continue;
            }

            try {
                $file = $this->channels->for($bot)->downloadFile($bot, (string) $image['file_id']);
            } catch (Throwable $exception) {
                report($exception);

                continue;
            }

            if ($file->contents === '' || strlen($file->contents) > $maxBytes) {
                continue;
            }

            $blocks[] = [
                'type' => 'image',
                'source' => [
                    'type' => 'base64',
                    'media_type' => $this->mediaType($file->path),
                    'data' => base64_encode($file->contents),
                ],
            ];
            $imagesLeft--;
        }

        return $blocks;
    }

    private function mediaType(string $path): string
    {
        return match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
            'png' => 'image/png',
            'webp' => 'image/webp',
            'gif' => 'image/gif',
            default => 'image/jpeg',
        };
    }

    /**
     * Fold messages that slid out of the window into the summary. Best effort: a failure only delays the summary.
     */
    public function summarizeIfNeeded(Bot $bot, Conversation $conversation, AgentBudget $budget): void
    {
        $oldestInWindow = $this->window($bot, $conversation)->first()?->id;

        if ($oldestInWindow === null || ! $budget->allowsAnotherStep()) {
            return;
        }

        $outside = $conversation->messages()
            ->with('contact')
            ->where('id', '<', $oldestInWindow)
            ->where('id', '>', (int) $conversation->summarized_until_message_id)
            ->orderBy('id')
            ->limit(self::SUMMARY_SOURCE_LIMIT)
            ->get();

        if ($outside->count() < (int) config('bots.memory.summarize_batch')) {
            return;
        }

        try {
            $response = $this->llm->driver()->chat(new LlmRequest(
                model: (string) config('bots.llm.claude.eval_model'),
                system: [new SystemBlock(self::SUMMARY_INSTRUCTIONS)],
                messages: [LlmMessage::user($this->summarySource($conversation, $outside))],
                timeoutSeconds: $budget->nextCallTimeout(),
            ));
        } catch (Throwable $exception) {
            report($exception);

            return;
        }

        if ($response->text() === '') {
            return;
        }

        $conversation->update([
            'summary' => $response->text(),
            'summarized_until_message_id' => $outside->last()->id,
        ]);
    }

    /**
     * @return Collection<int, Message>
     */
    private function window(Bot $bot, Conversation $conversation): Collection
    {
        return $conversation->messages()
            ->with('contact')
            ->orderByDesc('id')
            ->limit($bot->historyLimit())
            ->get()
            ->reverse()
            ->values();
    }

    /**
     * @param  Collection<int, Message>  $messages
     */
    private function summarySource(Conversation $conversation, Collection $messages): string
    {
        $lines = [];

        foreach ($messages as $message) {
            $speaker = $message->role === MessageRole::Assistant
                ? 'Assistant'
                : ($message->contact?->displayName() ?? 'User');

            $lines[] = $speaker.': '.$message->displayText();
        }

        return "Previous summary:\n".($conversation->summary ?: '(none)')."\n\nNext part of the transcript:\n".implode("\n", $lines);
    }
}
