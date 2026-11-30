<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ChatPurpose;
use App\Enums\ContactKind;
use App\Enums\MessageStatus;
use App\Models\Bot;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\ConversationCase;
use App\Models\Message;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakesBotProviders;
use Tests\TestCase;

/**
 * "/newticket" from our employee in a client's group: the "Start ticket" button, from Telegram.
 */
class NewTicketCommandTest extends TestCase
{
    use FakesBotProviders;
    use RefreshDatabase;

    private const GROUP = ['chat' => ['id' => -500, 'type' => 'group', 'title' => 'Korzinka support']];

    private const STAFF = ['from' => ['id' => 42]];

    private Bot $bot;

    private Conversation $chat;

    protected function setUp(): void
    {
        parent::setUp();

        // The platform as on the server: the agent is on, this client is not switched on, so tickets are made by hand.
        config(['bots.cases.auto_sort' => true]);

        $this->bot = Bot::factory()->withPublishedPrompt()->create(['username' => 'test_bot']);
        Contact::factory()->takingTickets()->create(['bot_id' => $this->bot->id, 'external_id' => '42', 'kind' => ContactKind::Staff]);
        $this->chat = Conversation::factory()->group()->create([
            'bot_id' => $this->bot->id, 'external_chat_id' => '-500', 'title' => 'Korzinka support', 'purpose' => ChatPurpose::Client,
        ]);
    }

    public function test_on_its_own_it_takes_the_recent_messages_and_creates_the_tickets_the_model_finds(): void
    {
        $this->fakeProviders([$this->claudeToolUse('propose_tickets', ['tickets' => [
            ['title' => 'Tarozi yonmayapti', 'description' => 'Tarozi yonmayapti.', 'messages' => [1, 2]],
            ['title' => 'Skaner kerak', 'description' => 'Yana bitta skaner kerak.', 'messages' => [3]],
        ]])]);

        $this->postUpdate($this->bot, $this->telegramUpdate('Весы не включаются', 1, self::GROUP));
        $this->postUpdate($this->bot, $this->telegramUpdate('Сейчас посмотрю', 2, self::GROUP + self::STAFF));
        $this->postUpdate($this->bot, $this->telegramUpdate('И ещё нужен сканер на вторую кассу', 3, self::GROUP));
        $this->assertSame(0, ConversationCase::count(), 'By hand: nothing is created until somebody asks.');

        $this->postUpdate($this->bot, $this->telegramUpdate('/newticket', 4, self::GROUP + self::STAFF))->assertNoContent();

        [$scale, $answer, $scanner, $command] = Message::where('role', 'user')->orderBy('id')->get()->all();

        $first = ConversationCase::where('topic', 'Tarozi yonmayapti')->sole();
        $second = ConversationCase::where('topic', 'Skaner kerak')->sole();
        $this->assertSame($first->id, $scale->fresh()->case_id);
        $this->assertSame($first->id, $answer->fresh()->case_id);
        $this->assertSame($second->id, $scanner->fresh()->case_id);
        $this->assertSame($answer->contact_id, $first->assigned_contact_id);
        $this->assertNull($command->fresh()->case_id, 'The command itself belongs to no ticket.');
        $this->assertSame(MessageStatus::Skipped, $command->fresh()->status, 'The bot does not answer the command.');
        $this->assertSame($scale->id, $this->chat->fresh()->tickets_from_message_id);

        $this->assertCount(1, $this->claudeRequests(), 'One call sorts the batch; the command is not answered by the model.');
        $this->assertStringNotContainsString('/newticket', $this->claudeRequests()[0]['messages'][0]['content']);

        $told = $this->telegramTexts();
        $this->assertCount(2, $told, 'The chat is told the number and the title of each ticket.');
        $this->assertStringContainsString('«Tarozi yonmayapti»', $told[0]);
        $this->assertStringContainsString('«Skaner kerak»', $told[1]);

        // The command is removed from the chat once its tickets exist.
        $deleted = Http::recorded(fn (Request $request): bool => str_contains($request->url(), 'deleteMessage'))->map(fn (array $pair): array => $pair[0]->data())->values();
        $this->assertCount(1, $deleted);
        $this->assertSame('-500', (string) $deleted[0]['chat_id']);
        $this->assertSame((int) $command->external_message_id, $deleted[0]['message_id']);
    }

    public function test_as_a_reply_it_starts_from_that_message_and_the_bot_name_may_follow_the_command(): void
    {
        $this->fakeProviders([$this->claudeToolUse('propose_tickets', ['tickets' => [
            ['title' => 'Skaner kerak', 'description' => 'Yana bitta skaner kerak.', 'messages' => [1]],
        ]])]);

        $this->postUpdate($this->bot, $this->telegramUpdate('Весы не включаются', 1, self::GROUP));
        $this->postUpdate($this->bot, $this->telegramUpdate('И ещё нужен сканер на вторую кассу', 2, self::GROUP));
        $scanner = Message::orderByDesc('id')->first();

        $this->postUpdate($this->bot, $this->telegramUpdate('/newticket@test_bot', 3, self::GROUP + self::STAFF + [
            'reply_to_message' => ['message_id' => (int) $scanner->external_message_id, 'from' => ['id' => 777], 'chat' => ['id' => -500]],
        ]));

        $content = $this->claudeRequests()[0]['messages'][0]['content'];
        $this->assertStringContainsString('И ещё нужен сканер на вторую кассу', $content);
        $this->assertStringNotContainsString('Весы не включаются', $content, 'Only the replied message and what follows it.');

        $ticket = ConversationCase::sole();
        $this->assertSame('Skaner kerak', $ticket->topic);
        $this->assertSame([$scanner->id], $ticket->messages()->where('role', 'user')->pluck('id')->all());
    }

    public function test_when_the_model_finds_nothing_or_fails_one_ticket_is_still_made(): void
    {
        $this->fakeProviders([$this->claudeText('No tool.')]);

        $this->postUpdate($this->bot, $this->telegramUpdate('Касса зависла, помогите', 1, self::GROUP));
        $this->postUpdate($this->bot, $this->telegramUpdate('/newticket', 2, self::GROUP + self::STAFF));

        $ticket = ConversationCase::sole();
        $this->assertSame('Касса зависла, помогите', $ticket->topic);
        $this->assertCount(1, $this->telegramTexts());
    }

    public function test_it_is_only_for_our_employees_in_client_chats_and_needs_a_message_of_the_client(): void
    {
        $this->fakeProviders([$this->claudeText('The bot answers as usual.')]);

        // A client writing the command: an ordinary message, nothing happens.
        $this->postUpdate($this->bot, $this->telegramUpdate('Касса зависла', 1, self::GROUP));
        $this->postUpdate($this->bot, $this->telegramUpdate('/newticket', 2, self::GROUP));
        $this->assertSame(0, ConversationCase::count());
        $this->assertSame([], $this->claudeRequests());

        // Our own group: no tickets there.
        Conversation::factory()->group()->create(['bot_id' => $this->bot->id, 'external_chat_id' => '-900', 'purpose' => ChatPurpose::Operators]);
        $this->postUpdate($this->bot, $this->telegramUpdate('/newticket', 3, ['chat' => ['id' => -900, 'type' => 'group', 'title' => 'RSG operators']] + self::STAFF));
        $this->assertSame(0, ConversationCase::count());

        // Nothing from the client since the last point: the bot says what to do, and no ticket is made.
        $this->chat->update(['tickets_from_message_id' => Message::max('id')]);
        $this->postUpdate($this->bot, $this->telegramUpdate('/newticket', 4, self::GROUP + self::STAFF));

        $this->assertSame(0, ConversationCase::count());
        $this->assertSame([], $this->claudeRequests());
        $this->assertStringContainsString('/newticket', collect($this->telegramTexts())->last());
        $this->assertCount(0, Http::recorded(fn (Request $request): bool => str_contains($request->url(), 'deleteMessage')), 'A command that made nothing stays, with the hint under it.');
    }
}
