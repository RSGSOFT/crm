<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\BotMode;
use App\Enums\GroupReplyMode;
use Database\Factories\BotFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Bot extends Model
{
    /** @use HasFactory<BotFactory> */
    use HasFactory;

    protected $guarded = [];

    protected $hidden = ['token', 'webhook_secret'];

    /**
     * Addresses (webhook and admin pages) use the uuid, so bot numbers are not exposed or guessable.
     */
    public function getRouteKeyName(): string
    {
        return 'uuid';
    }

    protected $attributes = ['mode' => 'answering'];

    protected function casts(): array
    {
        return [
            'token' => 'encrypted',
            'webhook_secret' => 'encrypted',
            'enabled_tools' => 'array',
            'group_reply_mode' => GroupReplyMode::class,
            'mode' => BotMode::class,
            'is_active' => 'boolean',
            'listen_voice' => 'boolean',
            'archived_at' => 'datetime',
        ];
    }

    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    public function promptVersions(): HasMany
    {
        return $this->hasMany(BotPromptVersion::class);
    }

    public function conversations(): HasMany
    {
        return $this->hasMany(Conversation::class);
    }

    public function knowledgeDocuments(): HasMany
    {
        return $this->hasMany(KnowledgeDocument::class);
    }

    public function releases(): HasMany
    {
        return $this->hasMany(BotRelease::class);
    }

    public function evalCases(): HasMany
    {
        return $this->hasMany(EvalCase::class);
    }

    public function evalRuns(): HasMany
    {
        return $this->hasMany(EvalRun::class);
    }

    public function currentRelease(): BelongsTo
    {
        return $this->belongsTo(BotRelease::class, 'current_release_id');
    }

    /**
     * The prompt the live bot answers with.
     */
    public function publishedPrompt(): ?BotPromptVersion
    {
        return $this->published_prompt_version_id === null
            ? null
            : $this->promptVersions()->whereKey($this->published_prompt_version_id)->first();
    }

    /**
     * The prompt version being edited, if there is one.
     */
    public function draftPrompt(): ?BotPromptVersion
    {
        return $this->promptVersions()->whereNull('published_at')->latest('version')->first();
    }

    public function resolvedModel(): string
    {
        return $this->model ?: (string) config('bots.llm.claude.default_model');
    }

    public function historyLimit(): int
    {
        return $this->max_history ?: (int) config('bots.memory.max_history');
    }

    /**
     * The bot's own setting, or the platform default when the bot has none.
     */
    public function groupReplyMode(): GroupReplyMode
    {
        return $this->group_reply_mode
            ?? GroupReplyMode::tryFrom((string) config('bots.telegram.group_reply_mode'))
            ?? GroupReplyMode::MentionOrReply;
    }

    /**
     * Whether voice messages are turned into text: the bot's own setting, or the platform default.
     */
    public function listensToVoice(): bool
    {
        return $this->listen_voice ?? (bool) config('bots.voice.listen');
    }

    /**
     * @return list<string>
     */
    public function enabledToolNames(): array
    {
        return array_values($this->enabled_tools ?? []);
    }
}
