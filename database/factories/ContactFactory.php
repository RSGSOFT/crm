<?php

namespace Database\Factories;

use App\Models\Bot;
use App\Models\Contact;
use App\Models\Position;
use App\Models\User;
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

    /**
     * One of ours in a position tickets are given to.
     */
    public function takingTickets(): static
    {
        return $this->afterCreating(function (Contact $contact): void {
            $position = Position::firstOrCreate(['workspace_id' => $contact->workspace_id, 'name' => 'Operator'], ['takes_tickets' => true]);
            $contact->update(['position_id' => $position->id]);
        });
    }

    /**
     * One of ours with a login to the panel in the role given (operator: a ticket may be given to them).
     */
    public function withLogin(string $role = 'operator'): static
    {
        return $this->afterCreating(function (Contact $contact) use ($role): void {
            $user = User::factory()->create();
            $user->workspaces()->attach($contact->workspace_id, ['role' => $role]);
            $contact->update(['user_id' => $user->id]);
        });
    }
}
