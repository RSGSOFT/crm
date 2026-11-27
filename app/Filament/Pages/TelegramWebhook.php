<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Channels\Exceptions\ChannelException;
use App\Channels\Telegram\BotInstaller;
use App\Channels\Telegram\TelegramChannel;
use App\Filament\Support\WorkspaceScope;
use App\Models\Bot;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Settings: whether Telegram delivers messages to this site, and the buttons
 * to connect or disconnect it. The bot token and the webhook secret are never shown.
 */
class TelegramWebhook extends Page
{
    protected string $view = 'filament.pages.telegram-webhook';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSignal;

    protected static ?string $slug = 'settings/webhook';

    protected static ?int $navigationSort = 1;

    /** @var list<array<string, mixed>> */
    public array $rows = [];

    public static function getNavigationLabel(): string
    {
        return __('Telegram webhook');
    }

    public static function getNavigationGroup(): string
    {
        return __('Settings');
    }

    public function getTitle(): string|Htmlable
    {
        return __('Telegram webhook');
    }

    /**
     * Only people who manage a workspace: connecting the bot is a setting, not daily work.
     */
    public static function canAccess(): bool
    {
        return WorkspaceScope::teachableWorkspaces() !== [];
    }

    public function mount(): void
    {
        $this->check();
    }

    /**
     * Asks Telegram where it currently sends each bot's messages.
     */
    public function check(): void
    {
        $telegram = app(TelegramChannel::class);
        $installer = app(BotInstaller::class);

        $this->rows = $this->bots()->map(function (Bot $bot) use ($telegram, $installer): array {
            $expected = $installer->webhookUrl($bot);
            $row = [
                'id' => $bot->id,
                'name' => $bot->name,
                'username' => $bot->username,
                'expected' => $expected,
                'secure' => str_starts_with($expected, 'https://'),
                'current' => null,
                'pending' => null,
                'last_error' => null,
                'last_error_at' => null,
                'buttons' => true,
                'state' => 'unknown',
                'problem' => null,
            ];

            try {
                $info = $telegram->webhookInfo($bot);
            } catch (ChannelException $exception) {
                return ['problem' => $exception->getMessage()] + $row;
            }

            $current = (string) ($info['url'] ?? '');

            return [
                'current' => $current === '' ? null : $current,
                'pending' => (int) ($info['pending_update_count'] ?? 0),
                'last_error' => $info['last_error_message'] ?? null,
                'last_error_at' => isset($info['last_error_date'])
                    ? Carbon::createFromTimestamp((int) $info['last_error_date'])->timezone((string) config('bots.timezone'))->format('Y-m-d H:i')
                    : null,
                // An older connection does not deliver button presses.
                'buttons' => in_array('callback_query', (array) ($info['allowed_updates'] ?? []), true),
                'state' => match (true) {
                    $current === '' => 'off',
                    $current === $expected => 'on',
                    default => 'elsewhere',
                },
            ] + $row;
        })->all();
    }

    public function connect(int $botId): void
    {
        $bot = $this->bot($botId);
        $url = app(BotInstaller::class)->webhookUrl($bot);

        if (! str_starts_with($url, 'https://')) {
            Notification::make()->danger()->title(__('Telegram accepts only https addresses. Set APP_URL in .env to the public https address of this site.'))->send();

            return;
        }

        try {
            app(TelegramChannel::class)->setWebhook($bot, $url);
        } catch (ChannelException $exception) {
            Notification::make()->danger()->title(__('Telegram refused the connection.'))->body($exception->getMessage())->send();

            return;
        }

        Notification::make()->success()->title(__('Connected. Telegram now sends messages to this site.'))->send();
        $this->check();
    }

    public function disconnect(int $botId): void
    {
        try {
            app(TelegramChannel::class)->deleteWebhook($this->bot($botId));
        } catch (ChannelException $exception) {
            Notification::make()->danger()->title(__('Telegram refused the request.'))->body($exception->getMessage())->send();

            return;
        }

        Notification::make()->success()->title(__('Disconnected. The bot receives nothing until it is connected again.'))->send();
        $this->check();
    }

    /**
     * @return Collection<int, Bot>
     */
    private function bots(): Collection
    {
        return WorkspaceScope::apply(Bot::query())
            ->where('channel', 'telegram')
            ->orderBy('id')
            ->get()
            ->filter(fn (Bot $bot): bool => WorkspaceScope::canTeach($bot->workspace_id))
            ->values();
    }

    private function bot(int $botId): Bot
    {
        $bot = $this->bots()->firstWhere('id', $botId);

        abort_if($bot === null, 403);

        return $bot;
    }
}
