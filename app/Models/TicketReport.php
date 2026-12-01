<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The AI's own solution of a ticket and, once the ticket is closed, its report.
 */
class TicketReport extends Model
{
    /** The AI's solution was what our people did. */
    public const string MATCHED = 'matched';

    public const string PARTLY = 'partly';

    public const string DIFFERENT = 'different';

    /** The knowledge base had nothing on this problem. */
    public const string NO_KNOWLEDGE = 'no_knowledge';

    /** The chat does not show how it was solved (a call, AnyDesk, a visit): the employee has to tell. */
    public const string NOT_IN_CHAT = 'not_in_chat';

    public const array VERDICTS = [self::MATCHED, self::PARTLY, self::DIFFERENT, self::NO_KNOWLEDGE, self::NOT_IN_CHAT];

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'used_knowledge' => 'boolean',
            'chunk_ids' => 'array',
            'solution_at' => 'datetime',
            'report_at' => 'datetime',
            'attempts' => 'integer',
        ];
    }

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(ConversationCase::class, 'case_id');
    }

    public function knowledgeDocument(): BelongsTo
    {
        return $this->belongsTo(KnowledgeDocument::class);
    }

    public static function verdictLabel(?string $verdict): string
    {
        return match ($verdict) {
            self::MATCHED => __('AI was right'),
            self::PARTLY => __('AI was partly right'),
            self::DIFFERENT => __('AI was wrong'),
            self::NO_KNOWLEDGE => __('No knowledge'),
            self::NOT_IN_CHAT => __('Not seen in the chat'),
            default => __('no report yet'),
        };
    }

    public static function verdictColor(?string $verdict): string
    {
        return match ($verdict) {
            self::MATCHED => 'success',
            self::PARTLY, self::NOT_IN_CHAT => 'warning',
            self::DIFFERENT, self::NO_KNOWLEDGE => 'danger',
            default => 'neutral',
        };
    }

    public static function confidenceLabel(?string $confidence): string
    {
        return match ($confidence) {
            'high' => __('sure'),
            'medium' => __('fairly sure'),
            'low' => __('not sure'),
            default => '—',
        };
    }
}
