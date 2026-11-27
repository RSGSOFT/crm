<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\FindsBot;
use App\Enums\GroupReplyMode;
use App\Tools\ToolRegistry;
use Illuminate\Console\Command;

class BotsConfigure extends Command
{
    use FindsBot;

    private const string PRIVACY_HINT = 'To see every group message the bot needs privacy mode off: @BotFather -> /setprivacy -> Disable (or make the bot a group admin).';

    protected $signature = 'bots:configure {bot : Bot id or uuid}
        {--group-reply= : mention_or_reply, always, or default (use the platform setting)}
        {--model= : Claude model id, or default (use the platform setting)}
        {--tools= : Comma-separated tools the bot may use, "all", or "none"}
        {--handoff-chat= : Telegram chat id of the operators\' chat, or "none"}';

    protected $description = 'Show or change the settings of one bot';

    public function handle(ToolRegistry $registry): int
    {
        $bot = $this->findBot((string) $this->argument('bot'));

        if ($bot === null) {
            return self::FAILURE;
        }

        $known = array_map(static fn ($tool): string => $tool->name(), $registry->all());

        $groupReply = $this->option('group-reply');
        $model = $this->option('model');
        $tools = $this->option('tools');
        $handoffChat = $this->option('handoff-chat');

        if (is_string($groupReply)) {
            $mode = GroupReplyMode::tryFrom($groupReply);

            if ($mode === null && $groupReply !== 'default') {
                $this->error('Group reply must be one of: '.implode(', ', array_column(GroupReplyMode::cases(), 'value')).', default.');

                return self::FAILURE;
            }

            $bot->group_reply_mode = $mode;
        }

        if (is_string($model)) {
            $bot->model = in_array(trim($model), ['', 'default'], true) ? null : trim($model);
        }

        if (is_string($tools)) {
            $names = match (trim($tools)) {
                'all' => $known,
                'none', '' => [],
                default => array_values(array_unique(array_filter(array_map('trim', explode(',', $tools))))),
            };

            $unknown = array_diff($names, $known);

            if ($unknown !== []) {
                $this->error('Unknown tool(s): '.implode(', ', $unknown).'. Known: '.implode(', ', $known).'.');

                return self::FAILURE;
            }

            sort($names);
            $bot->enabled_tools = $names;
        }

        if (is_string($handoffChat)) {
            $handoffChat = trim($handoffChat);

            if (! in_array($handoffChat, ['', 'none'], true) && preg_match('/^-?\d+$/', $handoffChat) !== 1) {
                $this->error('The handoff chat must be a Telegram chat id (a number, negative for groups) or "none".');

                return self::FAILURE;
            }

            $bot->handoff_chat_id = in_array($handoffChat, ['', 'none'], true) ? null : $handoffChat;
        }

        $bot->save();

        $this->table(['Setting', 'Value'], [
            ['Bot', "#{$bot->id} @{$bot->username}"],
            ['Model', $bot->resolvedModel().($bot->model === null ? ' (platform default)' : '')],
            ['Group reply', $bot->groupReplyMode()->value.($bot->group_reply_mode === null ? ' (platform default)' : '')],
            ['Tools', implode(', ', $bot->enabledToolNames()) ?: '(none)'],
            ['Handoff chat', $bot->handoff_chat_id ?: '(not set)'],
        ]);

        if ($bot->groupReplyMode() === GroupReplyMode::Always) {
            $this->warn(self::PRIVACY_HINT);
        }

        if (in_array('handoff_to_human', $bot->enabledToolNames(), true) && blank($bot->handoff_chat_id)) {
            $this->warn('handoff_to_human is on, but no handoff chat is set: the bot cannot pass a conversation to a person. Use --handoff-chat=<chat id>.');
        }

        return self::SUCCESS;
    }
}
