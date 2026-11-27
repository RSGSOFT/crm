<?php

declare(strict_types=1);

namespace App\Channels;

use App\Channels\Telegram\TelegramChannel;
use App\Models\Bot;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

final class ChannelManager
{
    /** @var array<string, class-string<Channel>> */
    private array $channels = [
        'telegram' => TelegramChannel::class,
    ];

    public function __construct(private readonly Container $container) {}

    public function for(Bot $bot): Channel
    {
        return $this->channel((string) $bot->channel);
    }

    public function channel(string $name): Channel
    {
        if (! isset($this->channels[$name])) {
            throw new InvalidArgumentException("Unknown channel [{$name}].");
        }

        return $this->container->make($this->channels[$name]);
    }

    /**
     * @param  class-string<Channel>  $channel
     */
    public function extend(string $name, string $channel): void
    {
        $this->channels[$name] = $channel;
    }
}
