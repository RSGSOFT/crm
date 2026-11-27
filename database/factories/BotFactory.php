<?php

namespace Database\Factories;

use App\Models\Bot;
use App\Models\BotPromptVersion;
use App\Models\Workspace;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Bot>
 */
class BotFactory extends Factory
{
    public function definition(): array
    {
        return [
            'workspace_id' => Workspace::factory(),
            'uuid' => (string) Str::uuid(),
            'name' => fake()->words(2, true),
            'channel' => 'telegram',
            'username' => 'test_bot',
            'token' => '123456:TEST-TOKEN',
            'webhook_secret' => 'test-secret',
            'is_active' => true,
        ];
    }

    public function inactive(): static
    {
        return $this->state(['is_active' => false]);
    }

    public function withPublishedPrompt(string $systemPrompt = 'You are a helpful shop assistant.'): static
    {
        return $this->afterCreating(function (Bot $bot) use ($systemPrompt): void {
            $version = BotPromptVersion::factory()->published()->create([
                'workspace_id' => $bot->workspace_id,
                'bot_id' => $bot->id,
                'system_prompt' => $systemPrompt,
            ]);

            $bot->update(['published_prompt_version_id' => $version->id]);
        });
    }
}
