<?php

declare(strict_types=1);

namespace App\Channels\Telegram;

use App\Channels\Exceptions\ChannelException;
use App\Enums\GroupReplyMode;
use App\Models\Bot;
use App\Models\Workspace;
use App\Releases\ReleaseManager;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Creates a Telegram bot record with its first published prompt, either from
 * the console (`bots:create`) or from TELEGRAM_BOT_TOKEN in .env (the seeder).
 * The token is always stored encrypted in the database; .env is only where it comes from.
 */
final class BotInstaller
{
    public const string DEFAULT_PROMPT = 'You are the assistant of our company. Answer briefly and politely. If you do not know something, say so.';

    public function __construct(
        private readonly TelegramChannel $telegram,
        private readonly ReleaseManager $releases,
    ) {}

    public function create(
        string $workspaceName,
        string $botName,
        string $token,
        string $username,
        ?string $model = null,
        string $prompt = self::DEFAULT_PROMPT,
        ?GroupReplyMode $groupReplyMode = null,
    ): Bot {
        return DB::transaction(function () use ($workspaceName, $botName, $token, $username, $model, $prompt, $groupReplyMode): Bot {
            $workspace = Workspace::firstOrCreate(
                ['slug' => Str::slug($workspaceName) ?: 'workspace'],
                ['name' => $workspaceName],
            );

            $bot = Bot::create([
                'workspace_id' => $workspace->id,
                'uuid' => (string) Str::uuid(),
                'name' => $botName,
                'channel' => 'telegram',
                'username' => $username,
                'token' => $token,
                'webhook_secret' => Str::random(48),
                'model' => filled($model) ? $model : null,
                'group_reply_mode' => $groupReplyMode,
                'is_active' => true,
            ]);

            $bot->promptVersions()->create([
                'workspace_id' => $workspace->id,
                'version' => 1,
                'system_prompt' => $prompt !== '' ? $prompt : self::DEFAULT_PROMPT,
            ]);

            $this->releases->publish($bot, note: 'First release');

            return $bot->refresh();
        });
    }

    /**
     * Makes sure the bot whose token is in .env exists: creates it, or stores a
     * changed token for the bot Telegram says the token belongs to.
     *
     * @return Bot|null null when TELEGRAM_BOT_TOKEN is empty
     *
     * @throws ChannelException when Telegram does not accept the token
     */
    public function fromEnv(): ?Bot
    {
        $token = trim((string) config('bots.telegram.default_bot.token'));

        if ($token === '') {
            return null;
        }

        $username = (string) ($this->telegram->getMe($token)['username'] ?? '');
        $bot = Bot::where('channel', 'telegram')->where('username', $username)->first();

        if ($bot === null) {
            return $this->create(
                trim((string) config('bots.telegram.default_bot.workspace')) ?: 'RSG',
                trim((string) config('bots.telegram.default_bot.name')) ?: $username,
                $token,
                $username,
            );
        }

        if ($bot->token !== $token) {
            $bot->update(['token' => $token]);
        }

        return $bot;
    }

    /**
     * The address Telegram must send this bot's updates to.
     *
     * @param  string|null  $base  public base URL, when APP_URL is not the public one
     */
    public function webhookUrl(Bot $bot, ?string $base = null): string
    {
        return rtrim((string) ($base ?: config('app.url')), '/').route('telegram.webhook', ['bot' => $bot->uuid], absolute: false);
    }
}
