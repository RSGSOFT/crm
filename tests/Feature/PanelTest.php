<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Livewire\Panel\Login;
use App\Livewire\Panel\Settings\Webhook;
use App\Models\Bot;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Support\FakesBotProviders;
use Tests\TestCase;

/**
 * The panel built on Livewire and Tailwind, at /panel.
 */
class PanelTest extends TestCase
{
    use FakesBotProviders;
    use RefreshDatabase;

    private Bot $bot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bot = Bot::factory()->withPublishedPrompt()->create(['username' => 'test_bot']);
    }

    public function test_a_guest_is_sent_to_the_login_form_and_a_member_logs_in(): void
    {
        $this->get('/panel')->assertRedirect('/panel/login');
        $this->get('/panel/login')->assertOk()->assertSee('Log in');

        $user = $this->member('operator', 'correct horse battery');

        Livewire::test(Login::class)
            ->set('email', strtoupper($user->email))
            ->set('password', 'wrong password')
            ->call('login')
            ->assertHasErrors('email');
        $this->assertGuest();

        Livewire::test(Login::class)
            ->set('email', $user->email)
            ->set('password', 'correct horse battery')
            ->call('login')
            ->assertHasNoErrors()
            ->assertRedirect('/panel');
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_person_with_no_role_cannot_log_in_and_the_form_is_rate_limited(): void
    {
        $stranger = User::factory()->create(['password' => 'correct horse battery']);

        Livewire::test(Login::class)->set('email', $stranger->email)->set('password', 'correct horse battery')->call('login')->assertHasErrors('email');
        $this->assertGuest();
        $this->actingAs($stranger)->get('/panel')->assertForbidden();
        auth()->logout();

        $page = Livewire::test(Login::class)->set('email', 'nobody@example.uz')->set('password', 'x');

        for ($attempt = 0; $attempt < 5; $attempt++) {
            $page->call('login');
        }

        $page->call('login')->assertSee('Too many attempts');
    }

    public function test_the_menu_follows_the_role(): void
    {
        $this->postUpdate($this->bot, $this->telegramUpdateWithFakes('Касса не печатает чек'));

        $this->actingAs($this->member('operator'))->get('/panel')
            ->assertOk()
            ->assertSee('Tickets')
            ->assertSee('Касса не печатает чек')
            ->assertDontSee('Knowledge')
            ->assertDontSee('Telegram webhook');

        $this->actingAs($this->member('ceo'))->get('/panel')->assertSee('Knowledge')->assertDontSee('Telegram webhook');
        $this->actingAs($this->member('admin'))->get('/panel')->assertSee('Knowledge')->assertSee('Telegram webhook');
    }

    public function test_the_panel_speaks_the_chosen_language_and_logs_out(): void
    {
        $this->actingAs($this->member('admin'));

        $this->withCookie('locale', 'uz')->get('/panel')->assertSee('Murojaatlar')->assertSee('Chiqish');

        $this->post('/panel/logout')->assertRedirect('/panel/login');
        $this->assertGuest();
    }

    public function test_an_admin_connects_the_webhook_and_others_cannot_open_the_setting(): void
    {
        config(['app.url' => 'https://crm.example.uz']);
        $url = 'https://crm.example.uz/tg/'.$this->bot->uuid;
        Http::fake(fn (Request $request) => Http::response(['ok' => true, 'result' => str_contains($request->url(), '/getWebhookInfo')
            ? ['url' => $url, 'pending_update_count' => 2, 'allowed_updates' => ['message', 'callback_query']]
            : true]));

        $this->actingAs($this->member('ceo'))->get('/panel/settings/webhook')->assertForbidden();
        $this->actingAs($this->member('operator'))->get('/panel/settings/webhook')->assertForbidden();

        $this->actingAs($this->member('admin'));
        $this->get('/panel/settings/webhook')->assertOk()->assertSee($url)->assertDontSee('TEST-TOKEN')->assertDontSee('test-secret');

        Livewire::test(Webhook::class)->call('connect', $this->bot->id)->assertSee('Connected. Telegram now sends messages to this site.');

        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/setWebhook') && $request['url'] === $url);

        $foreign = Bot::factory()->create();
        Livewire::test(Webhook::class)->call('disconnect', $foreign->id)->assertForbidden();
    }

    public function test_the_home_page_opens_for_everyone_in_the_chosen_language(): void
    {
        $this->get('/')->assertOk()->assertSee('Service and support for RSG clients')->assertSee('/panel/login');
        $this->withCookie('locale', 'uz')->get('/')->assertOk()->assertSee('Xodimlar uchun kirish');
    }

    private function member(string $role, ?string $password = null): User
    {
        $user = User::factory()->create($password === null ? [] : ['password' => $password]);
        $user->workspaces()->attach($this->bot->workspace_id, ['role' => $role]);

        return $user;
    }

    /**
     * @return array<string, mixed>
     */
    private function telegramUpdateWithFakes(string $text): array
    {
        $this->fakeProviders([$this->claudeText('Проверьте ленту.')]);

        return $this->telegramUpdate($text, 1, ['chat' => ['id' => -500, 'type' => 'group', 'title' => 'Korzinka support']]);
    }
}
