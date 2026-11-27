<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Channels\Exceptions\ChannelException;
use App\Channels\Telegram\TelegramChannel;
use App\Enums\GroupReplyMode;
use App\Models\Bot;
use App\Models\Workspace;
use App\Releases\ReleaseManager;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BotsCreate extends Command
{
    private const string DEFAULT_PROMPT = 'You are the assistant of our company. Answer briefly and politely. If you do not know something, say so.';

    protected $signature = 'bots:create';

    protected $description = 'Create a Telegram bot with its first published prompt (interactive)';

    public function handle(TelegramChannel $telegram, ReleaseManager $releases): int
    {
        $workspaceName = trim((string) $this->ask('Workspace name', Workspace::query()->value('name') ?? 'Default'));
        $botName = trim((string) $this->ask('Bot name'));
        $token = trim((string) $this->secret('Telegram bot token (from @BotFather)'));

        if ($workspaceName === '' || $botName === '' || $token === '') {
            $this->error('Workspace name, bot name and token are all required.');

            return self::FAILURE;
        }

        try {
            $username = (string) ($telegram->getMe($token)['username'] ?? '');
        } catch (ChannelException $exception) {
            $this->error('Telegram did not accept the token: '.$exception->getMessage());

            return self::FAILURE;
        }

        $model = trim((string) $this->ask('Claude model', (string) config('bots.llm.claude.default_model')));
        $prompt = trim((string) $this->ask('System prompt (can be changed later)', self::DEFAULT_PROMPT));
        $groupReplyMode = GroupReplyMode::from((string) $this->choice(
            'In group chats, answer',
            array_column(GroupReplyMode::cases(), 'value'),
            GroupReplyMode::MentionOrReply->value,
        ));

        $bot = DB::transaction(function () use ($workspaceName, $botName, $token, $username, $model, $prompt, $groupReplyMode, $releases): Bot {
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
                'model' => $model !== '' ? $model : null,
                'group_reply_mode' => $groupReplyMode,
                'is_active' => true,
            ]);

            $bot->promptVersions()->create([
                'workspace_id' => $workspace->id,
                'version' => 1,
                'system_prompt' => $prompt !== '' ? $prompt : self::DEFAULT_PROMPT,
            ]);

            $releases->publish($bot, note: 'First release');

            return $bot->refresh();
        });

        $this->info("Bot #{$bot->id} created: @{$username}");
        $this->line('Webhook URL: '.route('telegram.webhook', ['bot' => $bot->uuid]));
        $this->line("Next: php artisan bots:set-webhook {$bot->id}");

        if ($groupReplyMode === GroupReplyMode::Always) {
            $this->warn('To see every group message the bot needs privacy mode off: @BotFather -> /setprivacy -> Disable (or make the bot a group admin).');
        }

        return self::SUCCESS;
    }
}
