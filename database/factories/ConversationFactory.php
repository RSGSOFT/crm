<?php

namespace Database\Factories;

use App\Enums\ChatType;
use App\Enums\ConversationStatus;
use App\Models\Bot;
use App\Models\Conversation;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Conversation>
 */
class ConversationFactory extends Factory
{
    public function definition(): array
    {
        return [
            'bot_id' => Bot::factory(),
            'workspace_id' => fn (array $attributes) => Bot::findOrFail($attributes['bot_id'])->workspace_id,
            'external_chat_id' => (string) fake()->unique()->numberBetween(100000, 999999999),
            'chat_type' => ChatType::Private,
            'status' => ConversationStatus::Bot,
        ];
    }

    public function group(): static
    {
        return $this->state(['chat_type' => ChatType::Group, 'title' => 'Support group']);
    }

    public function handedToHuman(): static
    {
        return $this->state(['status' => ConversationStatus::Human]);
    }
}
