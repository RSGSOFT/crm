<?php

namespace Database\Factories;

use App\Models\Bot;
use App\Models\BotPromptVersion;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BotPromptVersion>
 */
class BotPromptVersionFactory extends Factory
{
    public function definition(): array
    {
        return [
            'bot_id' => Bot::factory(),
            'workspace_id' => fn (array $attributes) => Bot::findOrFail($attributes['bot_id'])->workspace_id,
            'version' => 1,
            'system_prompt' => fake()->paragraph(),
        ];
    }

    /**
     * Marks the version as published. The bot points at it only when its
     * `published_prompt_version_id` is set too (see BotFactory::withPublishedPrompt).
     */
    public function published(): static
    {
        return $this->state(['published_at' => now()]);
    }
}
