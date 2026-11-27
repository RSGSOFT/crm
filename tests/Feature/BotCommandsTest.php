<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\GroupReplyMode;
use App\Enums\MessageStatus;
use App\Jobs\ProcessIncomingMessage;
use App\Models\Bot;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Support\FakesBotProviders;
use Tests\TestCase;

class BotCommandsTest extends TestCase
{
    use FakesBotProviders;
    use RefreshDatabase;

    public function test_bots_create_makes_a_bot_with_a_published_prompt(): void
    {
        $this->fakeProviders();

        $this->artisan('bots:create')
            ->expectsQuestion('Workspace name', 'Tea House')
            ->expectsQuestion('Bot name', 'Tea support')
            ->expectsQuestion('Telegram bot token (from @BotFather)', '111:AAA')
            ->expectsQuestion('Claude model', 'claude-sonnet-5-5')
            ->expectsQuestion('System prompt (can be changed later)', 'You sell tea.')
            ->expectsChoice('In group chats, answer', 'always', ['mention_or_reply', 'always'])
            ->expectsOutputToContain('@test_bot')
            ->assertSuccessful();

        $bot = Bot::sole();
        $this->assertSame(GroupReplyMode::Always, $bot->group_reply_mode);
        $this->assertSame('Tea support', $bot->name);
        $this->assertSame('test_bot', $bot->username);
        $this->assertSame('111:AAA', $bot->token);
        $this->assertSame('claude-sonnet-5-5', $bot->model);
        $this->assertSame('tea-house', $bot->workspace->slug);
        $this->assertSame(48, strlen($bot->webhook_secret));
        $this->assertSame('You sell tea.', $bot->publishedPrompt()->system_prompt);

        $stored = $bot->getRawOriginal();
        $this->assertStringNotContainsString('111:AAA', $stored['token']);
        $this->assertStringNotContainsString($bot->webhook_secret, $stored['webhook_secret']);
    }

    public function test_bots_create_stops_when_telegram_rejects_the_token(): void
    {
        Http::fake(['api.telegram.org/*' => Http::response(['ok' => false, 'description' => 'Unauthorized'], 401)]);

        $this->artisan('bots:create')
            ->expectsQuestion('Workspace name', 'Tea House')
            ->expectsQuestion('Bot name', 'Tea support')
            ->expectsQuestion('Telegram bot token (from @BotFather)', 'bad')
            ->expectsOutputToContain('Telegram did not accept the token')
            ->assertFailed();

        $this->assertSame(0, Bot::count());
    }

    public function test_configure_changes_the_group_reply_mode_and_model_of_one_bot(): void
    {
        $bot = Bot::factory()->create();
        $other = Bot::factory()->create();

        $this->artisan('bots:configure', ['bot' => $bot->id, '--group-reply' => 'always', '--model' => 'claude-sonnet-5-5'])
            ->assertSuccessful();

        $bot->refresh();
        $this->assertSame(GroupReplyMode::Always, $bot->groupReplyMode());
        $this->assertSame('claude-sonnet-5-5', $bot->resolvedModel());
        $this->assertSame(GroupReplyMode::MentionOrReply, $other->fresh()->groupReplyMode());

        $this->artisan('bots:configure', ['bot' => $bot->uuid, '--group-reply' => 'default', '--model' => 'default'])
            ->assertSuccessful();

        $bot->refresh();
        $this->assertNull($bot->group_reply_mode);
        $this->assertSame(config('bots.llm.claude.default_model'), $bot->resolvedModel());
    }

    public function test_configure_rejects_an_unknown_group_reply_mode(): void
    {
        $bot = Bot::factory()->create();

        $this->artisan('bots:configure', ['bot' => $bot->id, '--group-reply' => 'sometimes'])->assertFailed();

        $this->assertNull($bot->fresh()->group_reply_mode);
    }

    public function test_set_webhook_registers_the_url_with_the_secret(): void
    {
        $this->fakeProviders();
        $bot = Bot::factory()->create();

        $this->artisan('bots:set-webhook', ['bot' => $bot->id, '--url' => 'https://bots.example.uz/'])->assertSuccessful();

        Http::assertSent(fn ($request): bool => str_ends_with($request->url(), '/bot123456:TEST-TOKEN/setWebhook')
            && $request['url'] === 'https://bots.example.uz/tg/'.$bot->uuid
            && $request['secret_token'] === 'test-secret'
            && $request['allowed_updates'] === ['message', 'callback_query']);
    }

    public function test_set_webhook_refuses_a_plain_http_url(): void
    {
        $this->fakeProviders();
        $bot = Bot::factory()->create();
        config(['app.url' => 'http://localhost:8000']);

        $this->artisan('bots:set-webhook', ['bot' => $bot->uuid])
            ->expectsOutputToContain('only HTTPS')
            ->assertFailed();

        Http::assertNothingSent();
    }

    public function test_recover_stuck_queues_unanswered_messages_once_per_conversation(): void
    {
        Queue::fake();
        $conversation = Conversation::factory()->create();
        $other = Conversation::factory()->create();

        $this->travelTo(now()->subSeconds(100), function () use ($conversation, $other): void {
            Message::factory()->count(2)->create(['conversation_id' => $conversation->id]);
            Message::factory()->create([
                'conversation_id' => $other->id, 'status' => MessageStatus::Processing, 'processing_started_at' => now(),
            ]);
            Message::factory()->answered()->create(['conversation_id' => $other->id]);
        });
        $fresh = Message::factory()->create(['conversation_id' => Conversation::factory()->create()->id]);

        $this->artisan('bots:recover-stuck')->expectsOutputToContain('Queued: 2, gave up: 0')->assertSuccessful();

        Queue::assertPushed(ProcessIncomingMessage::class, 2);
        $this->assertNull($fresh->fresh()->queued_at);
        $this->assertSame(3, Message::where('status', MessageStatus::Pending)->whereNotNull('queued_at')->count());

        $this->artisan('bots:recover-stuck')->expectsOutputToContain('Queued: 0, gave up: 0');
        Queue::assertPushed(ProcessIncomingMessage::class, 2);
    }

    public function test_recover_stuck_gives_up_on_very_old_messages(): void
    {
        Queue::fake();
        $message = $this->travelTo(now()->subSeconds(1000), fn () => Message::factory()->create());

        $this->artisan('bots:recover-stuck')->expectsOutputToContain('Queued: 0, gave up: 1');

        $this->assertSame(MessageStatus::Failed, $message->fresh()->status);
        Queue::assertNothingPushed();
    }
}
