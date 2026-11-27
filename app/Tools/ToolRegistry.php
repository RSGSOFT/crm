<?php

declare(strict_types=1);

namespace App\Tools;

use App\Llm\Data\ToolDefinition;
use App\Models\Bot;

/**
 * All tools the platform knows. A bot sees only those named in `bots.enabled_tools`.
 */
final class ToolRegistry
{
    /** @var array<string, BotTool> */
    private array $tools = [];

    public function register(BotTool $tool): void
    {
        $this->tools[$tool->name()] = $tool;
    }

    public function get(string $name): ?BotTool
    {
        return $this->tools[$name] ?? null;
    }

    /**
     * @return list<BotTool>
     */
    public function all(): array
    {
        ksort($this->tools);

        return array_values($this->tools);
    }

    /**
     * Sorted by name so the request prefix stays identical between calls (prompt caching).
     *
     * @return list<BotTool>
     */
    public function forBot(Bot $bot): array
    {
        $enabled = [];

        foreach ($bot->enabledToolNames() as $name) {
            if (isset($this->tools[$name])) {
                $enabled[$name] = $this->tools[$name];
            }
        }

        ksort($enabled);

        return array_values($enabled);
    }

    /**
     * @return list<ToolDefinition>
     */
    public function definitionsFor(Bot $bot): array
    {
        return array_map(
            static fn (BotTool $tool): ToolDefinition => new ToolDefinition($tool->name(), $tool->description(), $tool->schema()),
            $this->forBot($bot),
        );
    }

    public function isEnabledFor(Bot $bot, string $name): bool
    {
        return isset($this->tools[$name]) && in_array($name, $bot->enabledToolNames(), true);
    }
}
