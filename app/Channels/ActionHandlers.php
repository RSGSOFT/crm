<?php

declare(strict_types=1);

namespace App\Channels;

use App\Channels\Data\ActionReply;
use App\Channels\Data\IncomingAction;
use App\Models\Bot;
use Closure;

/**
 * Who answers which button. A module registers a handler under a name and
 * puts that name at the start of its buttons' data ("ticket:15:yes").
 */
final class ActionHandlers
{
    /** @var array<string, Closure(Bot, IncomingAction): ?ActionReply> */
    private array $handlers = [];

    /**
     * @param  Closure(Bot, IncomingAction): ?ActionReply  $handler
     */
    public function register(string $name, Closure $handler): void
    {
        $this->handlers[$name] = $handler;
    }

    public function handle(Bot $bot, IncomingAction $action): ?ActionReply
    {
        $handler = $this->handlers[$action->handler()] ?? null;

        return $handler === null ? null : $handler($bot, $action);
    }
}
