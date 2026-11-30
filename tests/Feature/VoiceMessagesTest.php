<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ChatPurpose;
use App\Enums\MessageStatus;
use App\Livewire\Panel\Bots\Settings as BotSettings;
use App\Livewire\Panel\Chats\Index as ChatIndex;
use App\Livewire\Panel\Settings\Recordings;
use App\Models\Bot;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\User;
use App\Speech\VoiceBacklog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Support\FakesBotProviders;
use Tests\TestCase;

class VoiceMessagesTest extends TestCase
{
    use FakesBotProviders;
    use RefreshDatabase;

    private Bot $bot;

    protected function setUp(): void
    {
        parent::setUp();

        config(['bots.voice.neuronai.api_key' => 'nai_test', 'bots.voice.listen' => false]);
        $this->bot = Bot::factory()->withPublishedPrompt()->create(['listen_voice' => true, 'username' => 'test_bot']);
    }

    public function test_a_voice_message_is_heard_and_answered_as_text(): void
    {
        $this->fakeSpeech('Принтер печатает пустой чек');
        $this->fakeProviders([$this->claudeText('Проверьте, той ли стороной вставлена лента.')]);

        $this->postUpdate($this->bot, $this->voiceUpdate())->assertNoContent();

        $message = Message::where('role', 'user')->sole();
        $this->assertSame(MessageStatus::Answered, $message->status);
        $this->assertSame('[voice message]: Принтер печатает пустой чек', $message->displayText());
        $this->assertSame('ru', $message->voiceBlocks()[0]['transcript_language']);
        $this->assertSame('[voice message]: Принтер печатает пустой чек', $this->claudeRequests()[0]['messages'][0]['content']);
        $this->assertSame(['Проверьте, той ли стороной вставлена лента.'], $this->telegramTexts());

        Http::assertSent(function (Request $request): bool {
            return str_contains($request->url(), 'my.neuronai.uz/api/v1/stt/transcribe')
                && $request->hasHeader('Authorization', 'Bearer nai_test')
                && $request->hasHeader('Idempotency-Key', 'voice-uv1')
                && $request->isMultipart();
        });
        Http::assertSent(fn (Request $request): bool => str_contains($request->url(), '/getFile') && $request['file_id'] === 'VOICE-1');
    }

    public function test_a_video_note_a_video_and_an_audio_file_are_heard_like_a_voice_message(): void
    {
        $this->fakeSpeech('Касса показывает ошибку фискального модуля');
        $this->fakeProviders([$this->claudeText('Проверьте кабель модуля.'), $this->claudeText('Понял.'), $this->claudeText('Хорошо.')]);

        $send = function (string $kind, array $file, int $updateId): void {
            $update = $this->telegramUpdate('', $updateId, [$kind => $file]);
            unset($update['message']['text']);
            $this->postUpdate($this->bot, $update);
        };

        $send('video_note', ['file_id' => 'ROUND-1', 'file_unique_id' => 'r1', 'duration' => 12, 'file_size' => 900_000], 1);
        $send('video', ['file_id' => 'VIDEO-1', 'file_unique_id' => 'v1', 'duration' => 30, 'file_size' => 4_000_000, 'mime_type' => 'video/quicktime', 'file_name' => 'kassa.mov'], 2);
        $send('audio', ['file_id' => 'AUDIO-1', 'file_unique_id' => 'a1', 'duration' => 20, 'file_size' => 300_000], 3);

        [$round, $video, $audio] = Message::where('role', 'user')->orderBy('id')->get()->all();
        $this->assertSame('[video message]: Касса показывает ошибку фискального модуля', $round->displayText());
        $this->assertSame('[video message]: Касса показывает ошибку фискального модуля', $video->displayText());
        $this->assertSame('[voice message]: Касса показывает ошибку фискального модуля', $audio->displayText());
        $this->assertSame('[video message]: Касса показывает ошибку фискального модуля', $this->claudeRequests()[0]['messages'][0]['content']);

        // The service is told what kind of file it gets.
        $bodies = Http::recorded(fn (Request $request): bool => str_contains($request->url(), 'my.neuronai.uz'))->map(fn (array $pair): string => $pair[0]->body())->values();
        $this->assertCount(3, $bodies);
        $this->assertStringContainsString('filename="video.mp4"', $bodies[0]);
        $this->assertStringContainsString('video/mp4', $bodies[0]);
        $this->assertStringContainsString('filename="kassa.mov"', $bodies[1]);
        $this->assertStringContainsString('video/quicktime', $bodies[1]);
        $this->assertStringContainsString('filename="audio.mp3"', $bodies[2]);
    }

    public function test_a_recording_is_sent_for_transcription_only_once(): void
    {
        $this->fakeSpeech('Здравствуйте');
        $this->fakeProviders([$this->claudeText('Здравствуйте!'), $this->claudeText('Да.')]);

        $this->postUpdate($this->bot, $this->voiceUpdate(1));
        $this->postUpdate($this->bot, $this->telegramUpdate('Вы тут?', 2));

        $this->assertSame(1, $this->speechCalls());
        $this->assertSame('[voice message]: Здравствуйте', $this->claudeRequests()[1]['messages'][0]['content']);
    }

    public function test_nothing_is_sent_when_listening_is_off_and_the_model_still_answers(): void
    {
        $this->bot->update(['listen_voice' => false]);
        $this->fakeSpeech('Не должно быть вызвано');
        $this->fakeProviders([$this->claudeText('Напишите, пожалуйста, текстом.')]);

        $this->postUpdate($this->bot, $this->voiceUpdate());

        $this->assertSame(0, $this->speechCalls());
        Http::assertNotSent(fn (Request $request): bool => str_contains($request->url(), '/getFile'));
        $this->assertSame('[voice message]', $this->claudeRequests()[0]['messages'][0]['content']);
        $this->assertSame(['Напишите, пожалуйста, текстом.'], $this->telegramTexts());
    }

    public function test_a_chat_can_be_set_differently_from_its_bot(): void
    {
        $this->bot->update(['listen_voice' => false]);
        Conversation::factory()->create(['bot_id' => $this->bot->id, 'external_chat_id' => '777', 'listen_voice' => true]);
        $this->fakeSpeech('Нужен мастер');
        $this->fakeProviders([$this->claudeText('Передаю.')]);

        $this->postUpdate($this->bot, $this->voiceUpdate());

        $this->assertSame(1, $this->speechCalls());
        $this->assertSame('[voice message]: Нужен мастер', Message::where('role', 'user')->sole()->displayText());
    }

    public function test_the_platform_default_applies_when_bot_and_chat_say_nothing(): void
    {
        $this->bot->update(['listen_voice' => null]);
        $conversation = Conversation::factory()->create(['bot_id' => $this->bot->id]);

        $this->assertFalse($conversation->listensToVoice());

        config(['bots.voice.listen' => true]);

        $this->assertTrue($conversation->fresh()->listensToVoice());
    }

    public function test_without_a_key_nothing_is_sent(): void
    {
        config(['bots.voice.neuronai.api_key' => null]);
        $this->fakeSpeech('Не должно быть вызвано');
        $this->fakeProviders([$this->claudeText('Напишите текстом.')]);

        $this->postUpdate($this->bot, $this->voiceUpdate());

        $this->assertSame(0, $this->speechCalls());
        $this->assertSame('[voice message]', $this->claudeRequests()[0]['messages'][0]['content']);
    }

    public function test_a_failed_transcription_does_not_stop_the_answer_and_is_not_retried(): void
    {
        Http::fake(['my.neuronai.uz/*' => Http::response(['error' => ['code' => 'insufficient_balance']], 402)]);
        $this->fakeProviders([$this->claudeText('Не расслышал, напишите текстом.'), $this->claudeText('Да.')]);

        $this->postUpdate($this->bot, $this->voiceUpdate(1));
        $this->postUpdate($this->bot, $this->telegramUpdate('Вы тут?', 2));

        $voice = Message::where('role', 'user')->orderBy('id')->first();
        $this->assertSame(MessageStatus::Answered, $voice->status);
        $this->assertStringContainsString('insufficient_balance', $voice->voiceBlocks()[0]['transcript_error']);
        $this->assertSame('[voice message]', $this->claudeRequests()[0]['messages'][0]['content']);
        $this->assertSame(1, $this->speechCalls());
    }

    public function test_a_recording_that_is_too_long_is_not_sent(): void
    {
        config(['bots.voice.max_seconds' => 60]);
        $this->fakeSpeech('Не должно быть вызвано');
        $this->fakeProviders([$this->claudeText('Слишком длинное сообщение, напишите текстом.')]);

        $this->postUpdate($this->bot, $this->voiceUpdate(1, ['voice' => ['duration' => 300]]));

        $this->assertSame(0, $this->speechCalls());
        $this->assertSame('too long', Message::where('role', 'user')->sole()->voiceBlocks()[0]['transcript_error']);
    }

    public function test_an_admin_sets_the_shortest_and_longest_recording_for_voice_and_for_video(): void
    {
        $admin = User::factory()->create();
        $admin->workspaces()->attach($this->bot->workspace_id, ['role' => 'admin']);
        $operator = User::factory()->create();
        $operator->workspaces()->attach($this->bot->workspace_id, ['role' => 'operator']);

        $this->actingAs($operator)->get('/panel/settings/recordings')->assertForbidden();
        $this->actingAs($admin)->get('/panel/settings/recordings')->assertOk()->assertSee('Voice messages and audio');

        Livewire::test(Recordings::class)
            ->assertSet('voiceMin', '0')
            ->assertSet('voiceMax', '120')
            ->set('voiceMin', '10')->set('voiceMax', '5')
            ->call('save')
            ->assertHasErrors('voiceMax')
            ->set('voiceMax', '9000')
            ->call('save')
            ->assertHasErrors('voiceMax')
            ->set('voiceMin', '3')->set('voiceMax', '60')->set('videoMin', '0')->set('videoMax', '300')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Saved');

        $this->fakeSpeech('Касса не включается');
        $this->fakeProviders([$this->claudeText('One.'), $this->claudeText('Two.'), $this->claudeText('Three.'), $this->claudeText('Four.')]);

        // Voice: 2 s is too short, 90 s too long, 30 s is heard.
        $this->postUpdate($this->bot, $this->voiceUpdate(1, ['voice' => ['duration' => 2, 'file_unique_id' => 'a']]));
        $this->postUpdate($this->bot, $this->voiceUpdate(2, ['voice' => ['duration' => 90, 'file_unique_id' => 'b']]));
        $this->postUpdate($this->bot, $this->voiceUpdate(3, ['voice' => ['duration' => 30, 'file_unique_id' => 'c']]));

        // Video has its own limits: 200 s is heard although a voice message of that length is not.
        $video = $this->telegramUpdate('', 4, ['video' => ['file_id' => 'VIDEO-1', 'file_unique_id' => 'd', 'duration' => 200, 'mime_type' => 'video/mp4', 'file_size' => 900_000]]);
        unset($video['message']['text']);
        $this->postUpdate($this->bot, $video);

        $blocks = Message::where('role', 'user')->orderBy('id')->get()->map(fn (Message $message): array => $message->voiceBlocks()[0])->all();
        $this->assertSame('too short', $blocks[0]['transcript_error']);
        $this->assertSame('too long', $blocks[1]['transcript_error']);
        $this->assertSame('Касса не включается', $blocks[2]['transcript']);
        $this->assertSame('Касса не включается', $blocks[3]['transcript']);
        $this->assertSame(2, $this->speechCalls());
    }

    public function test_group_talk_the_bot_does_not_answer_is_still_heard_as_context(): void
    {
        $this->fakeSpeech('Касса на втором этаже не включается');
        $this->fakeProviders([$this->claudeText('Проверьте питание кассы на втором этаже.')]);
        $group = ['chat' => ['id' => -500, 'type' => 'group', 'title' => 'Store support']];

        $this->postUpdate($this->bot, $this->voiceUpdate(1, $group));

        $heard = Message::sole();
        $this->assertSame(MessageStatus::Skipped, $heard->status);
        $this->assertSame('[voice message]', $heard->displayText(), 'The webhook itself sends nothing for transcription.');
        $this->assertSame(0, $this->speechCalls());

        // The scheduled task hears it within a minute, and only once.
        $this->assertSame(1, app(VoiceBacklog::class)->hearWaiting());
        $this->assertSame(0, app(VoiceBacklog::class)->hearWaiting());
        $this->assertSame(1, $this->speechCalls());
        $heard->refresh();
        $this->assertSame('[voice message]: Касса на втором этаже не включается', $heard->displayText());
        $this->assertSame([], $this->telegramTexts(), 'The bot was not addressed, so it stays silent.');

        $this->postUpdate($this->bot, $this->telegramUpdate('@test_bot что делать?', 2, $group));

        $this->assertStringContainsString(
            '[voice message]: Касса на втором этаже не включается',
            json_encode($this->claudeRequests()[0]['messages'], JSON_UNESCAPED_UNICODE),
        );
    }

    public function test_in_our_own_groups_the_text_is_written_under_the_recording_and_never_in_a_client_chat(): void
    {
        $this->fakeSpeech('Завтра везём два сканера в Корзинку');
        $this->fakeProviders([$this->claudeText('Not asked.')]);
        $ours = Conversation::factory()->group()->create(['bot_id' => $this->bot->id, 'external_chat_id' => '-900', 'purpose' => ChatPurpose::Operators]);
        Conversation::factory()->group()->create(['bot_id' => $this->bot->id, 'external_chat_id' => '-500', 'purpose' => ChatPurpose::Client]);

        $this->postUpdate($this->bot, $this->voiceUpdate(1, ['chat' => ['id' => -900, 'type' => 'group', 'title' => 'RSG operators']]));
        $this->postUpdate($this->bot, $this->voiceUpdate(2, ['chat' => ['id' => -500, 'type' => 'group', 'title' => 'Store support'], 'voice' => ['file_unique_id' => 'other']]));

        $this->assertSame(2, app(VoiceBacklog::class)->hearWaiting());

        // One line, in our group only, as a reply to the recording.
        $sent = Http::recorded(fn (Request $request): bool => str_contains($request->url(), '/sendMessage'))->map(fn (array $pair): array => $pair[0]->data())->values();
        $voice = Message::where('conversation_id', $ours->id)->sole();
        $this->assertCount(1, $sent);
        $this->assertSame('-900', (string) $sent[0]['chat_id']);
        $this->assertStringContainsString('Завтра везём два сканера в Корзинку', (string) $sent[0]['text']);
        $this->assertStringContainsString((string) $voice->external_message_id, json_encode($sent[0]));
        $this->assertTrue($voice->voiceBlocks()[0]['transcript_shown']);

        // Never twice, and it can be switched off.
        $this->assertSame(0, app(VoiceBacklog::class)->hearWaiting());
        config(['bots.voice.show_in_our_chats' => false]);
        $this->postUpdate($this->bot, $this->voiceUpdate(3, ['chat' => ['id' => -900, 'type' => 'group', 'title' => 'RSG operators'], 'voice' => ['file_unique_id' => 'third']]));
        $this->assertSame(1, app(VoiceBacklog::class)->hearWaiting());
        $this->assertCount(1, Http::recorded(fn (Request $request): bool => str_contains($request->url(), '/sendMessage')));
    }

    public function test_group_talk_is_not_heard_when_listening_is_off_for_that_group(): void
    {
        Conversation::factory()->group()->create(['bot_id' => $this->bot->id, 'external_chat_id' => '-500', 'listen_voice' => false]);
        $this->fakeSpeech('Не должно быть вызвано');
        $this->fakeProviders();

        $this->postUpdate($this->bot, $this->voiceUpdate(1, ['chat' => ['id' => -500, 'type' => 'group', 'title' => 'Store support']]));

        $this->assertSame(0, app(VoiceBacklog::class)->hearWaiting());
        $this->assertSame(0, $this->speechCalls());
        $this->assertSame('[voice message]', Message::sole()->displayText());
    }

    public function test_the_scheduled_task_tries_a_failed_recording_again_a_few_times_and_then_gives_up(): void
    {
        config(['bots.voice.tries' => 3, 'bots.admin.telegram_chat_id' => '-777']);
        Http::fake(['my.neuronai.uz/*' => Http::response(['error' => ['code' => 'service_unavailable']], 503)]);
        $this->fakeProviders([$this->claudeText('Не расслышал, напишите текстом.')]);

        $this->postUpdate($this->bot, $this->voiceUpdate(1));

        $voice = Message::where('role', 'user')->sole();
        $this->assertSame(MessageStatus::Answered, $voice->status, 'The answer did not wait for the recording.');
        $this->assertSame(1, $voice->voiceBlocks()[0]['transcript_attempts']);

        $this->assertSame(1, app(VoiceBacklog::class)->hearWaiting());
        $this->assertSame(1, app(VoiceBacklog::class)->hearWaiting());
        $this->assertSame(0, app(VoiceBacklog::class)->hearWaiting(), 'After three attempts the recording is left alone.');

        $block = $voice->fresh()->voiceBlocks()[0];
        $this->assertSame(3, $block['transcript_attempts']);
        $this->assertStringContainsString('service_unavailable', $block['transcript_error']);
        $this->assertSame(3, $this->speechCalls());

        // The administrator gets the recording itself and the answer of the service, once.
        $forwards = Http::recorded(fn (Request $request): bool => str_contains($request->url(), 'forwardMessage'))->map(fn (array $pair): array => $pair[0]->data())->values();
        $this->assertCount(1, $forwards);
        $this->assertSame('-777', (string) $forwards[0]['chat_id']);
        $this->assertSame((int) $voice->external_message_id, $forwards[0]['message_id']);
        $this->assertSame((string) $voice->conversation->external_chat_id, (string) $forwards[0]['from_chat_id']);

        $report = collect($this->telegramTexts())->last();
        $this->assertStringContainsString('could not be turned into text after 3 attempts', $report);
        $this->assertStringContainsString('service_unavailable', $report);
        $this->assertTrue($block['transcript_reported']);
    }

    public function test_the_scheduled_task_leaves_final_failures_old_recordings_and_waiting_answers_alone(): void
    {
        config(['bots.voice.max_seconds' => 60]);
        $this->fakeSpeech('Не должно быть вызвано');
        $this->fakeProviders([$this->claudeText('Слишком длинное сообщение.')]);
        $group = ['chat' => ['id' => -500, 'type' => 'group', 'title' => 'Store support']];

        $this->postUpdate($this->bot, $this->voiceUpdate(1, ['voice' => ['duration' => 300]]));
        $this->postUpdate($this->bot, $this->voiceUpdate(2, $group));
        $this->postUpdate($this->bot, $this->voiceUpdate(3, $group));

        [$old, $waiting] = Message::where('status', MessageStatus::Skipped)->orderBy('id')->get()->all();
        $old->forceFill(['created_at' => now()->subDays(2)])->save();
        $waiting->update(['status' => MessageStatus::Pending]);

        $this->assertSame(0, app(VoiceBacklog::class)->hearWaiting());
        $this->assertSame(0, $this->speechCalls());

        config(['bots.voice.cron' => false]);
        $waiting->update(['status' => MessageStatus::Skipped]);
        $this->assertSame(0, app(VoiceBacklog::class)->hearWaiting(), 'The task can be switched off.');
    }

    public function test_the_bot_setting_is_saved_from_the_admin_form(): void
    {
        $this->actingAs($this->teacher());

        Livewire::test(BotSettings::class, ['bot' => $this->bot->uuid])
            ->assertSet('listenVoice', '1')
            ->set('listenVoice', '0')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertFalse($this->bot->fresh()->listen_voice);

        Livewire::test(BotSettings::class, ['bot' => $this->bot->uuid])
            ->assertSet('listenVoice', '0')
            ->set('listenVoice', '')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertNull($this->bot->fresh()->listen_voice);

        Livewire::test(BotSettings::class, ['bot' => $this->bot->uuid])->assertSet('listenVoice', '');
    }

    public function test_an_admin_sets_listening_for_one_chat_and_sees_only_real_chats_of_their_workspace(): void
    {
        $chat = Conversation::factory()->group()->create(['bot_id' => $this->bot->id, 'title' => 'Store support']);
        Conversation::factory()->create(['bot_id' => $this->bot->id, 'source' => 'test', 'title' => 'Sandbox chat']);
        Conversation::factory()->group()->create(['title' => 'Foreign group']);
        $this->actingAs($this->teacher());

        $this->get('/panel/chats')
            ->assertOk()
            ->assertSee('Store support')
            ->assertSee('chat_id '.$chat->external_chat_id)
            ->assertSee('Now: turned into text')
            ->assertDontSee('Sandbox chat')
            ->assertDontSee('Foreign group');

        Livewire::test(ChatIndex::class)->call('setVoice', $chat->id, '0')->assertSee('Now: not turned into text');
        $this->assertFalse($chat->fresh()->listen_voice);

        Livewire::test(ChatIndex::class)->call('setVoice', $chat->id, 'bot');
        $this->assertNull($chat->fresh()->listen_voice);
    }

    public function test_the_setting_for_all_chats_is_changed_on_the_same_page_and_a_missing_key_is_shown(): void
    {
        $chat = Conversation::factory()->group()->create(['bot_id' => $this->bot->id, 'title' => 'Store support']);
        $this->actingAs($this->teacher());

        Livewire::test(ChatIndex::class)->call('setBotVoice', $this->bot->id, '0')->assertSee('Now: not turned into text');
        $this->assertFalse($this->bot->fresh()->listen_voice);
        $this->assertFalse($chat->fresh()->listensToVoice());

        Livewire::test(ChatIndex::class)->call('setBotVoice', $this->bot->id, 'default');
        $this->assertNull($this->bot->fresh()->listen_voice);

        config(['bots.voice.neuronai.api_key' => null]);
        $this->get('/panel/chats')->assertSee('NEURONAI_API_KEY is empty');
    }

    public function test_the_ceo_sees_chats_but_cannot_change_listening_and_a_foreign_chat_is_refused(): void
    {
        $chat = Conversation::factory()->group()->create(['bot_id' => $this->bot->id, 'title' => 'Store support']);
        $foreign = Conversation::factory()->group()->create(['title' => 'Foreign group']);

        $this->actingAs($this->teacher('ceo'));
        $this->get('/panel/chats')->assertOk()->assertSee('Store support')->assertDontSee('wire:click="edit(', false);
        Livewire::test(ChatIndex::class)->call('setVoice', $chat->id, '0')->assertForbidden();
        Livewire::test(ChatIndex::class)->call('setBotVoice', $this->bot->id, '0')->assertForbidden();
        $this->assertNull($chat->fresh()->listen_voice);

        $this->actingAs($this->teacher());
        Livewire::test(ChatIndex::class)->call('setVoice', $foreign->id, '1')->assertNotFound();
    }

    private function teacher(string $role = 'admin'): User
    {
        $user = User::factory()->create();
        $user->workspaces()->attach($this->bot->workspace_id, ['role' => $role]);

        return $user;
    }

    private function fakeSpeech(string $text): void
    {
        Http::fake(['my.neuronai.uz/*' => Http::response([
            'data' => ['text' => $text, 'language' => 'ru', 'duration_seconds' => 4.2, 'segments' => [], 'cost' => 4.2, 'balance' => 900],
            'request_id' => 'req_1',
        ])]);
    }

    private function speechCalls(): int
    {
        return Http::recorded(fn (Request $request): bool => str_contains($request->url(), 'my.neuronai.uz'))->count();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function voiceUpdate(int $updateId = 1001, array $overrides = []): array
    {
        $update = $this->telegramUpdate('', $updateId, array_replace_recursive([
            'voice' => ['file_id' => 'VOICE-1', 'file_unique_id' => 'uv1', 'duration' => 4, 'mime_type' => 'audio/ogg', 'file_size' => 12_000],
        ], $overrides));
        unset($update['message']['text']);

        return $update;
    }
}
