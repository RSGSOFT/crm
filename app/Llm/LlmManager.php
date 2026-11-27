<?php

declare(strict_types=1);

namespace App\Llm;

use App\Llm\Claude\ClaudeDriver;
use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

final class LlmManager
{
    /** @var array<string, class-string<LlmDriver>> */
    private array $drivers = [
        'claude' => ClaudeDriver::class,
    ];

    public function __construct(private readonly Container $container) {}

    public function driver(?string $name = null): LlmDriver
    {
        $name ??= (string) config('bots.llm.default_driver');

        if (! isset($this->drivers[$name])) {
            throw new InvalidArgumentException("Unknown LLM driver [{$name}].");
        }

        return $this->container->make($this->drivers[$name]);
    }

    /**
     * @param  class-string<LlmDriver>  $driver
     */
    public function extend(string $name, string $driver): void
    {
        $this->drivers[$name] = $driver;
    }
}
