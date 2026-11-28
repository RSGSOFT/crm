<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use Database\Factories\MessageFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Message extends Model
{
    /** @use HasFactory<MessageFactory> */
    use HasFactory;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'role' => MessageRole::class,
            'status' => MessageStatus::class,
            'content' => 'array',
            'processing_started_at' => 'datetime',
            'queued_at' => 'datetime',
            'busy_notified_at' => 'datetime',
        ];
    }

    public function bot(): BelongsTo
    {
        return $this->belongsTo(Bot::class);
    }

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function contact(): BelongsTo
    {
        return $this->belongsTo(Contact::class);
    }

    public function promptVersion(): BelongsTo
    {
        return $this->belongsTo(BotPromptVersion::class, 'prompt_version_id');
    }

    public function case(): BelongsTo
    {
        return $this->belongsTo(ConversationCase::class, 'case_id');
    }

    /**
     * Content blocks of the photos attached to this message.
     *
     * @return list<array{type: string, file_id: string, unique_id?: string|null}>
     */
    public function imageBlocks(): array
    {
        return array_values(array_filter(
            $this->content ?? [],
            static fn (array $block): bool => ($block['type'] ?? null) === 'image' && filled($block['file_id'] ?? null),
        ));
    }

    /**
     * @return list<array{type: string, text: string}>
     */
    public static function textContent(string $text): array
    {
        return [['type' => 'text', 'text' => $text]];
    }

    /**
     * Content blocks of the files sent as documents in this message.
     *
     * @return list<array<string, mixed>>
     */
    public function documentBlocks(): array
    {
        return array_values(array_filter(
            $this->content ?? [],
            static fn (array $block): bool => ($block['type'] ?? null) === 'document' && filled($block['file_id'] ?? null),
        ));
    }

    /**
     * Content blocks of the voice recordings in this message.
     *
     * @return list<array<string, mixed>>
     */
    public function voiceBlocks(): array
    {
        return array_values(array_filter(
            $this->content ?? [],
            static fn (array $block): bool => ($block['type'] ?? null) === 'voice' && filled($block['file_id'] ?? null),
        ));
    }

    /**
     * A recording nobody has tried to turn into text yet.
     *
     * @param  array<string, mixed>  $block
     */
    public static function isUnheardVoice(array $block): bool
    {
        return ($block['type'] ?? null) === 'voice'
            && filled($block['file_id'] ?? null)
            && ! array_key_exists('transcript', $block)
            && ! array_key_exists('transcript_error', $block);
    }

    /**
     * A recording whose transcription failed for a passing reason (the service did not answer) and may be tried again.
     *
     * @param  array<string, mixed>  $block
     */
    public static function isRetryableVoice(array $block): bool
    {
        return ($block['type'] ?? null) === 'voice'
            && filled($block['file_id'] ?? null)
            && ! array_key_exists('transcript', $block)
            && array_key_exists('transcript_error', $block)
            && isset($block['transcript_attempts'])
            && (int) $block['transcript_attempts'] < (int) config('bots.voice.tries');
    }

    public function needsTranscript(): bool
    {
        foreach ($this->content ?? [] as $block) {
            if (self::isUnheardVoice($block)) {
                return true;
            }
        }

        return false;
    }

    /**
     * The message as one line of transcript: its text, "[photo]" for each attached photo,
     * and "[voice message]" for each recording, followed by what was said when it is known.
     */
    public function displayText(): string
    {
        $line = $this->text();

        // A picture that was read says what is on it; one that was not is just "[photo]".
        foreach ($this->imageBlocks() as $image) {
            $reading = (array) ($image['reading'] ?? []);

            $seen = match (true) {
                filled($reading['anydesk_id'] ?? null) => 'AnyDesk ID '.$reading['anydesk_id'],
                ($reading['kind'] ?? null) === 'payment' && filled($reading['payment_amount'] ?? null) => trim('payment '.$reading['payment_amount'].', '.($reading['payment_date'] ?? ''), ', '),
                default => trim((string) ($reading['summary'] ?? '')),
            };

            $line = trim($line.' [photo'.($seen === '' ? '' : ': '.$seen).']');
        }

        foreach ($this->documentBlocks() as $document) {
            $line = trim($line.' [file'.(filled($document['name'] ?? null) ? ': '.$document['name'] : '').']');
        }

        foreach ($this->voiceBlocks() as $voice) {
            $said = trim((string) ($voice['transcript'] ?? ''));
            $mark = str_starts_with((string) ($voice['mime'] ?? ''), 'video/') ? '[video message]' : '[voice message]';
            $line = trim($line.' '.$mark.($said === '' ? '' : ': '.$said));
        }

        return $line;
    }

    /**
     * Plain text of the message: its text blocks joined together.
     */
    public function text(): string
    {
        $parts = [];

        foreach ($this->content ?? [] as $block) {
            if (($block['type'] ?? null) === 'text') {
                $parts[] = (string) $block['text'];
            }
        }

        return trim(implode("\n", $parts));
    }
}
