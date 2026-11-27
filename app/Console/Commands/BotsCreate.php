<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Channels\Exceptions\ChannelException;
use App\Channels\Telegram\BotInstaller;
use App\Channels\Telegram\TelegramChannel;
use App\Enums\GroupReplyMode;
use App\Models\Workspace;
use Illuminate\Console\Command;

class BotsCreate extends Command
{
    protected $signature = 'bots:create';

    protected $description = 'Create a Telegram bot with its first published prompt (interactive)';

    public function handle(TelegramChannel $telegram, BotInstaller $installer): int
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
        $prompt = trim((string) $this->ask('System prompt (can be changed later)', BotInstaller::DEFAULT_PROMPT));
        $groupReplyMode = GroupReplyMode::from((string) $this->choice(
            'In group chats, answer',
            array_column(GroupReplyMode::cases(), 'value'),
            GroupReplyMode::MentionOrReply->value,
        ));

        $bot = $installer->create($workspaceName, $botName, $token, $username, $model, $prompt, $groupReplyMode);

        $this->info("Bot #{$bot->id} created: @{$username}");
        $this->line('Webhook URL: '.$installer->webhookUrl($bot));
        $this->line("Next: php artisan bots:set-webhook {$bot->id}");

        if ($groupReplyMode === GroupReplyMode::Always) {
            $this->warn('To see every group message the bot needs privacy mode off: @BotFather -> /setprivacy -> Disable (or make the bot a group admin).');
        }

        return self::SUCCESS;
    }
}
