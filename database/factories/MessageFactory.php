<?php

namespace Database\Factories;

use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Message>
 */
class MessageFactory extends Factory
{
    public function definition(): array
    {
        return [
            'conversation_id' => Conversation::factory(),
            'bot_id' => fn (array $attributes) => Conversation::findOrFail($attributes['conversation_id'])->bot_id,
            'workspace_id' => fn (array $attributes) => Conversation::findOrFail($attributes['conversation_id'])->workspace_id,
            'role' => MessageRole::User,
            'content' => Message::textContent(fake()->sentence()),
            'status' => MessageStatus::Pending,
        ];
    }

    public function text(string $text): static
    {
        return $this->state(['content' => Message::textContent($text)]);
    }

    public function fromAssistant(): static
    {
        return $this->state(['role' => MessageRole::Assistant, 'status' => MessageStatus::Sent]);
    }

    public function answered(): static
    {
        return $this->state(['status' => MessageStatus::Answered]);
    }
}
