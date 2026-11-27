<?php

namespace Database\Factories;

use App\Models\Bot;
use App\Models\Contact;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Contact>
 */
class ContactFactory extends Factory
{
    public function definition(): array
    {
        return [
            'bot_id' => Bot::factory(),
            'workspace_id' => fn (array $attributes) => Bot::findOrFail($attributes['bot_id'])->workspace_id,
            'external_id' => (string) fake()->unique()->numberBetween(100000, 999999999),
            'username' => fake()->userName(),
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'language_code' => 'ru',
        ];
    }
}
