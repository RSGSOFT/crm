<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ChatType;
use App\Enums\GroupReplyMode;
use App\Enums\MessageRole;
use App\Enums\MessageStatus;
use App\Jobs\ProcessIncomingMessage;
use App\Models\Bot;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakesBotProviders;
use Tests\TestCase;

class TelegramWebhookTest extends TestCase
{
    use FakesBotProviders;
    use RefreshDatabase;

    public function test_it_saves_the_message_and_answers_after_the_response(): void
    {
        Bus::fake();
        $bot = Bot::factory()->withPublishedPrompt()->create();

        $this->postUpdate($bot, $this->telegramUpdate('Здравствуйте, есть ли доставка?'))->assertNoContent();

        $message = Message::sole();
        $this->assertSame(MessageRole::User, $message->role);
        $this->assertSame(MessageStatus::Pending, $message->status);
        $this->assertSame('Здравствуйте, есть ли доставка?', $message->text());
        $this->assertSame($bot->workspace_id, $message->workspace_id);

        $contact = Contact::sole();
        $this->assertSame('777', $contact->external_id);
        $this->assertSame('Aziz Karimov', $contact->displayName());

        $conversation = Conversation::sole();
        $this->assertSame(ChatType::Private, $conversation->chat_type);
        $this->assertSame($contact->id, $conversation->contact_id);

        Bus::assertDispatchedAfterResponse(ProcessIncomingMessage::class, fn (ProcessIncomingMessage $job): bool => $job->messageId === $message->id);
    }

    public function test_a_repeated_update_is_not_processed_twice(): void
    {
        Bus::fake();
        $bot = Bot::factory()->withPublishedPrompt()->create();
        $update = $this->telegramUpdate('Привет');

        $this->postUpdate($bot, $update)->assertNoContent();
        $this->postUpdate($bot, $update)->assertNoContent();

        $this->assertSame(1, Message::count());
        $this->assertDatabaseCount('processed_updates', 1);
        Bus::assertDispatchedAfterResponseTimes(ProcessIncomingMessage::class, 1);
    }

    public function test_the_same_update_id_on_another_bot_is_a_different_update(): void
    {
        Bus::fake();
        $first = Bot::factory()->withPublishedPrompt()->create();
        $second = Bot::factory()->withPublishedPrompt()->create();

        $this->postUpdate($first, $this->telegramUpdate('Привет'))->assertNoContent();
        $this->postUpdate($second, $this->telegramUpdate('Привет'))->assertNoContent();

        $this->assertSame(2, Message::count());
    }

    public function test_a_wrong_or_missing_secret_is_rejected(): void
    {
        Bus::fake();
        $bot = Bot::factory()->create();

        $this->postUpdate($bot, $this->telegramUpdate('Привет'), secret: 'wrong')->assertForbidden();
        $this->postUpdate($bot, $this->telegramUpdate('Привет'), secret: null)->assertForbidden();

        $this->assertSame(0, Message::count());
        Bus::assertNothingDispatched();
    }

    public function test_an_inactive_or_unknown_bot_is_not_found(): void
    {
        $bot = Bot::factory()->inactive()->create();

        $this->postUpdate($bot, $this->telegramUpdate('Привет'))->assertNotFound();
        $this->postJson('/tg/00000000-0000-4000-8000-000000000000', $this->telegramUpdate('Привет'))->assertNotFound();
    }

    public function test_updates_without_text_are_acknowledged_and_ignored(): void
    {
        Bus::fake();
        $bot = Bot::factory()->create();

        $this->postUpdate($bot, ['update_id' => 5, 'my_chat_member' => ['chat' => ['id' => 1]]])->assertNoContent();
        $this->postUpdate($bot, $this->telegramUpdate('', 6))->assertNoContent();

        $this->assertSame(0, Message::count());
        Bus::assertNothingDispatched();
    }

    public function test_group_chatter_is_kept_for_context_but_not_answered(): void
    {
        Bus::fake();
        $bot = Bot::factory()->withPublishedPrompt()->create();
        $group = ['chat' => ['id' => -100500, 'type' => 'supergroup', 'title' => 'Клиенты']];

        $this->postUpdate($bot, $this->telegramUpdate('Коллеги, кто на связи?', 1, $group))->assertNoContent();

        $this->assertSame(MessageStatus::Skipped, Message::sole()->status);
        $this->assertNull(Conversation::sole()->contact_id);
        Bus::assertNothingDispatched();
    }

    public function test_a_group_message_that_mentions_or_replies_to_the_bot_is_answered(): void
    {
        Bus::fake();
        $bot = Bot::factory()->withPublishedPrompt()->create();
        $group = ['chat' => ['id' => -100500, 'type' => 'supergroup', 'title' => 'Клиенты']];

        $this->postUpdate($bot, $this->telegramUpdate('@Test_Bot сколько стоит доставка?', 1, $group))->assertNoContent();
        $this->postUpdate($bot, $this->telegramUpdate('А в Самарканд?', 2, $group + [
            'reply_to_message' => ['message_id' => 1, 'from' => ['id' => 42, 'is_bot' => true, 'username' => 'test_bot']],
        ]))->assertNoContent();

        $this->assertSame(2, Message::where('status', MessageStatus::Pending)->count());
        $this->assertSame(1, Conversation::count());
        Bus::assertDispatchedAfterResponseTimes(ProcessIncomingMessage::class, 2);
    }

    public function test_a_bot_set_to_always_answers_every_group_message_while_other_bots_do_not(): void
    {
        Bus::fake();
        $talkative = Bot::factory()->withPublishedPrompt()->create(['group_reply_mode' => GroupReplyMode::Always]);
        $quiet = Bot::factory()->withPublishedPrompt()->create();
        $group = ['chat' => ['id' => -100500, 'type' => 'supergroup', 'title' => 'Клиенты']];

        $this->postUpdate($talkative, $this->telegramUpdate('Коллеги, кто на связи?', 1, $group))->assertNoContent();
        $this->postUpdate($quiet, $this->telegramUpdate('Коллеги, кто на связи?', 1, $group))->assertNoContent();

        $this->assertSame(MessageStatus::Pending, Message::whereRelation('conversation', 'bot_id', $talkative->id)->sole()->status);
        $this->assertSame(MessageStatus::Skipped, Message::whereRelation('conversation', 'bot_id', $quiet->id)->sole()->status);
        Bus::assertDispatchedAfterResponseTimes(ProcessIncomingMessage::class, 1);
    }

    public function test_a_conversation_handed_to_a_human_is_not_answered_by_the_bot(): void
    {
        Bus::fake();
        $bot = Bot::factory()->withPublishedPrompt()->create();
        Conversation::factory()->handedToHuman()->create(['bot_id' => $bot->id, 'external_chat_id' => '777']);

        $this->postUpdate($bot, $this->telegramUpdate('Вы тут?'))->assertNoContent();

        $this->assertSame(MessageStatus::Skipped, Message::sole()->status);
        Bus::assertNothingDispatched();
    }

    public function test_end_to_end_the_bot_replies_in_telegram_with_the_prompt_from_the_database(): void
    {
        $this->fakeProviders([$this->claudeText('Да, доставляем по всему Узбекистану.')]);
        $bot = Bot::factory()->withPublishedPrompt('You sell tea. Delivery is available across Uzbekistan.')->create();

        $this->postUpdate($bot, $this->telegramUpdate('Есть ли доставка?'))->assertNoContent();

        $this->assertSame(['Да, доставляем по всему Узбекистану.'], $this->telegramTexts());
        $this->assertStringContainsString('You sell tea.', $this->claudeRequests()[0]['system'][1]['text']);

        $reply = Message::where('role', MessageRole::Assistant)->sole();
        $this->assertSame('Да, доставляем по всему Узбекистану.', $reply->text());
        $this->assertSame(MessageStatus::Answered, Message::where('role', MessageRole::User)->sole()->status);

        Http::assertSent(fn ($request): bool => str_contains($request->url(), '/sendChatAction'));
    }
}
