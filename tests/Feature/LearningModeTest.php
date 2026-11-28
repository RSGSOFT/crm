<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Crm\SolvedQuestion;
use App\Enums\BotMode;
use App\Enums\ChatPurpose;
use App\Enums\ContactKind;
use App\Enums\MessageStatus;
use App\Livewire\Panel\Bots\Settings as BotSettings;
use App\Models\Bot;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\ConversationCase;
use App\Models\Message;
use App\Models\TeachingRelay;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Support\FakesBotProviders;
use Tests\TestCase;

/**
 * Learning mode: the bot answers no client by itself; questions go to the teachers, their replies go back.
 */
class LearningModeTest extends TestCase
{
    use FakesBotProviders;
    use RefreshDatabase;

    private const TEACHERS = ['chat' => ['id' => -800, 'type' => 'group', 'title' => 'RSG teaching']];

    private const STAFF = ['from' => ['id' => 42, 'first_name' => 'Aziz']];

    private Bot $bot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bot = Bot::factory()->withPublishedPrompt()->create(['username' => 'test_bot', 'mode' => 'learning', 'teaching_chat_id' => '-800']);
        Contact::factory()->create(['bot_id' => $this->bot->id, 'external_id' => '42', 'first_name' => 'Aziz', 'kind' => ContactKind::Staff]);
        $this->fakeProviders([$this->claudeText('The model must not be asked.')]);
    }

    public function test_a_private_question_goes_to_the_teachers_and_their_reply_goes_back(): void
    {
        $this->postUpdate($this->bot, $this->telegramUpdate('Tarozi yonmayapti, nima qilay?', 1))->assertNoContent();
        $this->postUpdate($this->bot, $this->telegramUpdate('Javob bering', 2));

        $this->assertSame([], $this->claudeRequests(), 'The bot does not answer a client by itself.');
        $this->assertSame(MessageStatus::Skipped, Message::where('role', 'user')->orderBy('id')->first()->status);

        $texts = $this->telegramTexts();
        $this->assertStringContainsString('Tarozi yonmayapti, nima qilay?', $texts[0]);
        $this->assertStringContainsString('from_id 777', $texts[0]);
        $this->assertStringContainsString('передано специалисту', $texts[1], 'The client is told once, in their Telegram language.');
        $this->assertStringContainsString('Javob bering', $texts[2]);
        $this->assertCount(3, $texts, 'The second message brings no second notice.');
        $this->assertSame(['-800', '777', '-800'], $this->sentTo());

        $relay = TeachingRelay::orderBy('id')->first();
        $this->assertSame('-800', $relay->teaching_chat_id);
        $this->assertSame(2, TeachingRelay::count());
        $this->assertNull($relay->answered_at);

        // The teaching group is known from the bot's settings, so it never becomes a client or a "new" group.
        $this->postUpdate($this->bot, $this->telegramUpdate('Quvvat simini tekshiring', 3, self::TEACHERS + self::STAFF + [
            'reply_to_message' => ['message_id' => (int) $relay->teaching_message_id, 'from' => ['id' => 1, 'is_bot' => true], 'chat' => ['id' => -800]],
        ]));

        $this->assertSame(ChatPurpose::Teaching, Conversation::where('external_chat_id', '-800')->sole()->purpose);

        $texts = $this->telegramTexts();
        $this->assertSame('Quvvat simini tekshiring', $texts[3], 'The person gets the teacher\'s words as the bot\'s answer.');
        $this->assertSame('777', $this->sentTo()[3]);
        $this->assertSame('Passed on.', $texts[4]);

        $relay->refresh();
        $this->assertNotNull($relay->answered_at);
        $this->assertSame(Contact::where('external_id', '42')->sole()->id, $relay->answered_by_contact_id);
        $this->assertSame('Quvvat simini tekshiring', $relay->conversation->messages()->where('role', 'assistant')->orderByDesc('id')->first()->text());
        $this->assertSame([], $this->claudeRequests());
    }

    public function test_only_our_employee_answers_and_talk_in_the_teaching_group_that_is_no_reply_is_just_recorded(): void
    {
        $this->postUpdate($this->bot, $this->telegramUpdate('Savol', 1));
        $relay = TeachingRelay::sole();
        $reply = ['reply_to_message' => ['message_id' => (int) $relay->teaching_message_id, 'from' => ['id' => 1], 'chat' => ['id' => -800]]];

        // A stranger in the group replies: nothing goes to the client.
        $this->postUpdate($this->bot, $this->telegramUpdate('Men javob beraman', 2, self::TEACHERS + ['from' => ['id' => 900]] + $reply));
        $this->assertNull($relay->fresh()->answered_at);
        $this->assertStringContainsString('Only our employees', collect($this->telegramTexts())->last());

        // Ordinary talk in the teaching group.
        $before = count($this->telegramTexts());
        $this->postUpdate($this->bot, $this->telegramUpdate('Kim javob beradi?', 3, self::TEACHERS + self::STAFF));
        $this->assertCount($before, $this->telegramTexts());
        $this->assertSame([], $this->claudeRequests());
    }

    public function test_in_groups_the_bot_only_records_and_our_employees_still_get_answers_in_private(): void
    {
        $group = ['chat' => ['id' => -500, 'type' => 'group', 'title' => 'Korzinka support']];
        Conversation::factory()->group()->create(['bot_id' => $this->bot->id, 'external_chat_id' => '-500', 'purpose' => ChatPurpose::Client]);

        $this->postUpdate($this->bot, $this->telegramUpdate('@test_bot tarozi yonmayapti', 1, $group));

        $this->assertSame([], $this->claudeRequests(), 'Even when called by name in a group.');
        $this->assertSame([], $this->telegramTexts());
        $this->assertSame(MessageStatus::Skipped, Message::sole()->status);
        $this->assertSame(0, TeachingRelay::count(), 'Group talk is not sent to the teachers.');

        // "Is it solved?" is a message of the bot to a client: not in learning mode.
        $ticket = ConversationCase::sole();
        $ticket->update(['first_reply_at' => now()->subHour(), 'last_message_at' => now()->subHour()]);
        Message::factory()->create(['conversation_id' => $ticket->conversation_id, 'bot_id' => $this->bot->id, 'workspace_id' => $this->bot->workspace_id, 'case_id' => $ticket->id, 'role' => 'assistant']);
        $this->assertFalse(app(SolvedQuestion::class)->ask($ticket->fresh()));

        // Our employee writing to the bot in private tries it out: the model answers.
        $this->postUpdate($this->bot, $this->telegramUpdate('Salom, bot', 2, self::STAFF + ['chat' => ['id' => 42, 'type' => 'private']]));
        $this->assertCount(1, $this->claudeRequests());
    }

    public function test_without_a_teaching_group_the_operators_group_stands_in_and_answering_mode_is_untouched(): void
    {
        $this->bot->update(['teaching_chat_id' => null, 'handoff_chat_id' => '-900']);

        $this->postUpdate($this->bot, $this->telegramUpdate('Savol', 1));
        $this->assertSame('-900', TeachingRelay::sole()->teaching_chat_id);

        // No group at all: the message is kept, nobody is told anything.
        $this->bot->update(['handoff_chat_id' => null]);
        $before = count($this->telegramTexts());
        $this->postUpdate($this->bot, $this->telegramUpdate('Yana savol', 2, ['chat' => ['id' => 778, 'type' => 'private'], 'from' => ['id' => 778]]));
        $this->assertCount($before, $this->telegramTexts());
        $this->assertSame(1, TeachingRelay::count());
        $this->assertSame([], $this->claudeRequests());

        // Answering mode: the bot answers as before.
        $this->bot->update(['mode' => 'answering']);
        $this->postUpdate($this->bot, $this->telegramUpdate('Salom', 3, ['chat' => ['id' => 779, 'type' => 'private'], 'from' => ['id' => 779]]));
        $this->assertCount(1, $this->claudeRequests());
    }

    public function test_an_admin_switches_the_mode_and_sets_the_teaching_group_in_the_bot_settings(): void
    {
        $this->bot->update(['mode' => 'answering', 'teaching_chat_id' => null]);
        $admin = User::factory()->create();
        $admin->workspaces()->attach($this->bot->workspace_id, ['role' => 'admin']);
        $this->actingAs($admin);

        Livewire::test(BotSettings::class, ['bot' => $this->bot->uuid])
            ->assertSet('mode', 'answering')
            ->assertSee('Teaching group chat id')
            ->set('mode', 'nonsense')
            ->call('save')
            ->assertHasErrors('mode')
            ->set('mode', 'learning')
            ->set('teachingChatId', 'abc')
            ->call('save')
            ->assertHasErrors('teachingChatId')
            ->set('teachingChatId', '-100800')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(BotMode::Learning, $this->bot->fresh()->mode);
        $this->assertSame('-100800', $this->bot->fresh()->teaching_chat_id);
        $this->assertSame(BotMode::Answering, Bot::factory()->create()->fresh()->mode, 'A bot answers unless it is switched to learning.');
    }

    /**
     * Chat ids of every text the bot sent, in order.
     *
     * @return list<string>
     */
    private function sentTo(): array
    {
        return Http::recorded(fn (Request $request): bool => str_contains($request->url(), 'sendMessage'))
            ->map(fn (array $pair): string => (string) $pair[0]->data()['chat_id'])
            ->values()
            ->all();
    }
}
