<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Filament\Pages\TelegramWebhook;
use App\Models\Bot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\TestCase;

class TelegramWebhookSettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_seeder_creates_the_bot_from_the_token_in_env_and_keeps_it_encrypted(): void
    {
        config(['bots.telegram.default_bot' => ['token' => '111:ENV-TOKEN', 'name' => 'RSG Support', 'workspace' => 'RSG']]);
        $this->fakeTelegram();

        $this->artisan('db:seed', ['--class' => 'BotSeeder'])->assertSuccessful();
        $this->artisan('db:seed', ['--class' => 'BotSeeder'])->assertSuccessful();

        $bot = Bot::sole();
        $this->assertSame('RSG Support', $bot->name);
        $this->assertSame('rsg_bot', $bot->username);
        $this->assertSame('111:ENV-TOKEN', $bot->token);
        $this->assertSame('rsg', $bot->workspace->slug);
        $this->assertNotNull($bot->published_prompt_version_id);
        $this->assertStringNotContainsString('ENV-TOKEN', (string) $bot->getRawOriginal('token'), 'The token is encrypted in the database.');

        config(['bots.telegram.default_bot.token' => '111:NEW-TOKEN']);
        $this->artisan('db:seed', ['--class' => 'BotSeeder']);

        $this->assertSame('111:NEW-TOKEN', Bot::sole()->token, 'A changed token replaces the stored one.');
    }

    public function test_without_a_token_or_with_a_wrong_one_no_bot_is_created(): void
    {
        config(['bots.telegram.default_bot.token' => null]);
        $this->artisan('db:seed', ['--class' => 'BotSeeder'])->assertSuccessful();

        config(['bots.telegram.default_bot.token' => 'bad']);
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'Unauthorized'], 401)]);
        $this->artisan('db:seed', ['--class' => 'BotSeeder'])->expectsOutputToContain('did not accept')->assertSuccessful();

        $this->assertSame(0, Bot::count());
    }

    public function test_the_settings_page_shows_the_state_and_never_the_token_or_the_secret(): void
    {
        config(['app.url' => 'https://crm.example.uz']);
        $bot = Bot::factory()->create(['token' => '123456:SECRET-TOKEN', 'webhook_secret' => 'very-secret']);
        $this->fakeTelegram(['url' => '', 'pending_update_count' => 0]);
        $this->actingAs($this->member($bot, 'admin'));

        $this->get('/admin/settings/webhook')
            ->assertOk()
            ->assertSee('Not connected')
            ->assertSee('https://crm.example.uz/tg/'.$bot->uuid)
            ->assertDontSee('SECRET-TOKEN')
            ->assertDontSee('very-secret');
    }

    public function test_an_admin_connects_checks_and_disconnects_the_bot(): void
    {
        config(['app.url' => 'https://crm.example.uz']);
        $bot = Bot::factory()->create();
        $url = 'https://crm.example.uz/tg/'.$bot->uuid;
        $this->fakeTelegram(['url' => $url, 'pending_update_count' => 3, 'allowed_updates' => ['message', 'callback_query']]);
        $this->actingAs($this->member($bot, 'admin'));

        $page = Livewire::test(TelegramWebhook::class)->call('connect', $bot->id)->assertSee('Connected')->assertSee('3');

        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/setWebhook')
            && $request['url'] === $url
            && $request['secret_token'] === 'test-secret'
            && $request['allowed_updates'] === ['message', 'callback_query']);

        $page->call('disconnect', $bot->id);

        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/deleteWebhook'));
    }

    public function test_connecting_needs_a_public_https_address(): void
    {
        config(['app.url' => 'http://localhost:8000']);
        $bot = Bot::factory()->create();
        $this->fakeTelegram(['url' => '']);
        $this->actingAs($this->member($bot, 'admin'));

        Livewire::test(TelegramWebhook::class)->call('connect', $bot->id);

        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/setWebhook'));
    }

    public function test_only_an_admin_opens_the_page_and_only_for_their_own_bot(): void
    {
        $bot = Bot::factory()->create();
        $foreign = Bot::factory()->create(['name' => 'Foreign bot']);
        $this->fakeTelegram(['url' => '']);

        $this->actingAs($this->member($bot, 'ceo'))->get('/admin/settings/webhook')->assertForbidden();
        $this->actingAs($this->member($bot, 'operator'))->get('/admin/settings/webhook')->assertForbidden();

        $this->actingAs($this->member($bot, 'admin'));
        $this->get('/admin/settings/webhook')->assertOk()->assertDontSee('Foreign bot');
        Livewire::test(TelegramWebhook::class)->call('connect', $foreign->id)->assertForbidden();
    }

    private function member(Bot $bot, string $role): User
    {
        $user = User::factory()->create();
        $user->workspaces()->attach($bot->workspace_id, ['role' => $role]);

        return $user;
    }

    /**
     * @param  array<string, mixed>  $webhookInfo
     */
    private function fakeTelegram(array $webhookInfo = []): void
    {
        Http::fake(function (Request $request) use ($webhookInfo) {
            $result = match (true) {
                str_contains($request->url(), '/getMe') => ['username' => 'rsg_bot'],
                str_contains($request->url(), '/getWebhookInfo') => $webhookInfo,
                default => true,
            };

            return Http::response(['ok' => true, 'result' => $result]);
        });
    }
}
