<?php

declare(strict_types=1);

namespace App\Livewire\Panel\Settings;

use App\Channels\Exceptions\ChannelException;
use App\Channels\Telegram\BotInstaller;
use App\Channels\Telegram\TelegramChannel;
use App\Filament\Support\WorkspaceScope;
use App\Models\Bot;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Livewire\Attributes\Layout;
use Livewire\Component;

/**
 * Settings: whether Telegram delivers messages to this site, with buttons to
 * connect and disconnect. The bot token and the webhook secret are never shown.
 */
#[Layout('layouts.panel')]
class Webhook extends Component
{
    /** @var list<array<string, mixed>> */
    public array $rows = [];

    /** @var array{kind: string, text: string}|null */
    public ?array $notice = null;

    public function mount(): void
    {
        // Connecting the bot is a setting, not daily work: admins only.
        abort_unless(WorkspaceScope::teachableWorkspaces() !== [], 403);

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
            $this->say('danger', __('Telegram accepts only https addresses. Set APP_URL in .env to the public https address of this site.'));

            return;
        }

        try {
            app(TelegramChannel::class)->setWebhook($bot, $url);
        } catch (ChannelException $exception) {
            $this->say('danger', __('Telegram refused the connection.').' '.$exception->getMessage());

            return;
        }

        $this->check();
        $this->say('success', __('Connected. Telegram now sends messages to this site.'));
    }

    public function disconnect(int $botId): void
    {
        try {
            app(TelegramChannel::class)->deleteWebhook($this->bot($botId));
        } catch (ChannelException $exception) {
            $this->say('danger', __('Telegram refused the request.').' '.$exception->getMessage());

            return;
        }

        $this->check();
        $this->say('success', __('Disconnected. The bot receives nothing until it is connected again.'));
    }

    public function render(): View
    {
        return view('livewire.panel.settings.webhook')->title(__('Telegram webhook'));
    }

    private function say(string $kind, string $text): void
    {
        $this->notice = ['kind' => $kind, 'text' => $text];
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
