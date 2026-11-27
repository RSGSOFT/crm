<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\MessageStatus;
use App\Jobs\ProcessIncomingMessage;
use App\Models\Bot;
use App\Models\Message;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Tests\Support\FakesBotProviders;
use Tests\TestCase;

class PhotoMessagesTest extends TestCase
{
    use FakesBotProviders;
    use RefreshDatabase;

    private const array PHOTO = [
        ['file_id' => 'SMALL', 'file_unique_id' => 'u1', 'file_size' => 20_000],
        ['file_id' => 'LARGE', 'file_unique_id' => 'u2', 'file_size' => 900_000],
        ['file_id' => 'HUGE', 'file_unique_id' => 'u3', 'file_size' => 9_000_000],
    ];

    public function test_a_photo_is_saved_with_its_caption_and_the_largest_allowed_size(): void
    {
        Bus::fake();
        $bot = Bot::factory()->withPublishedPrompt()->create();

        $this->postUpdate($bot, $this->photoUpdate('Что это за модель?'))->assertNoContent();

        $message = Message::sole();
        $this->assertSame(MessageStatus::Pending, $message->status);
        $this->assertSame('Что это за модель?', $message->text());
        $this->assertSame('Что это за модель? [photo]', $message->displayText());
        $this->assertSame('LARGE', $message->imageBlocks()[0]['file_id']);
        Bus::assertDispatchedAfterResponse(ProcessIncomingMessage::class);
    }

    public function test_a_photo_without_a_caption_is_still_a_message(): void
    {
        Bus::fake();
        $bot = Bot::factory()->withPublishedPrompt()->create();

        $this->postUpdate($bot, $this->photoUpdate(null))->assertNoContent();

        $this->assertSame('[photo]', Message::sole()->displayText());
    }

    public function test_the_model_sees_the_photo_of_the_message_it_is_answering(): void
    {
        $this->fakeProviders([$this->claudeText('Это кондиционер серии X.')]);
        $bot = Bot::factory()->withPublishedPrompt()->create();

        $this->postUpdate($bot, $this->photoUpdate('Что это за модель?'));

        $content = $this->claudeRequests()[0]['messages'][0]['content'];
        $this->assertSame(['type' => 'text', 'text' => 'Что это за модель? [photo]'], $content[0]);
        $this->assertSame('image', $content[1]['type']);
        $this->assertSame('base64', $content[1]['source']['type']);
        $this->assertSame('image/jpeg', $content[1]['source']['media_type']);
        $this->assertNotSame('', base64_decode($content[1]['source']['data'], true));

        Http::assertSent(fn ($request): bool => str_contains($request->url(), '/getFile') && $request['file_id'] === 'LARGE');
        $this->assertSame(['Это кондиционер серии X.'], $this->telegramTexts());
    }

    public function test_a_photo_from_an_earlier_turn_is_only_a_mark_in_the_history(): void
    {
        $this->fakeProviders([$this->claudeText('Кондиционер.'), $this->claudeText('Да, есть в наличии.')]);
        $bot = Bot::factory()->withPublishedPrompt()->create();

        $this->postUpdate($bot, $this->photoUpdate('Что это?', 1));
        $this->postUpdate($bot, $this->telegramUpdate('А он есть в наличии?', 2));

        $this->assertSame([
            ['role' => 'user', 'content' => 'Что это? [photo]'],
            ['role' => 'assistant', 'content' => 'Кондиционер.'],
            ['role' => 'user', 'content' => 'А он есть в наличии?'],
        ], $this->claudeRequests()[1]['messages']);
    }

    public function test_a_photo_that_cannot_be_downloaded_does_not_stop_the_answer(): void
    {
        Http::fake(['api.telegram.org/*/getFile' => Http::response(['ok' => false, 'description' => 'file is too big'], 400)]);
        $this->fakeProviders([$this->claudeText('Не вижу фото, опишите, пожалуйста.')]);
        $bot = Bot::factory()->withPublishedPrompt()->create();

        $this->postUpdate($bot, $this->photoUpdate('Посмотрите'));

        $this->assertSame('Посмотрите [photo]', $this->claudeRequests()[0]['messages'][0]['content']);
        $this->assertSame(MessageStatus::Answered, Message::where('role', 'user')->sole()->status);
    }

    public function test_photos_are_not_downloaded_when_vision_is_switched_off(): void
    {
        config(['bots.vision.enabled' => false]);
        $this->fakeProviders([$this->claudeText('Опишите, что на фото.')]);
        $bot = Bot::factory()->withPublishedPrompt()->create();

        $this->postUpdate($bot, $this->photoUpdate('Посмотрите'));

        $this->assertSame('Посмотрите [photo]', $this->claudeRequests()[0]['messages'][0]['content']);
        Http::assertNotSent(fn ($request): bool => str_contains($request->url(), '/getFile'));
    }

    public function test_the_reply_records_the_prompt_version_that_produced_it(): void
    {
        $this->fakeProviders([$this->claudeText('Здравствуйте!')]);
        $bot = Bot::factory()->withPublishedPrompt()->create();

        $this->postUpdate($bot, $this->telegramUpdate('Привет'));

        $this->assertSame($bot->publishedPrompt()->id, Message::where('role', 'assistant')->sole()->prompt_version_id);
    }

    /**
     * @return array<string, mixed>
     */
    private function photoUpdate(?string $caption, int $updateId = 1001): array
    {
        $update = $this->telegramUpdate('', $updateId, ['photo' => self::PHOTO] + ($caption === null ? [] : ['caption' => $caption]));
        unset($update['message']['text']);

        return $update;
    }
}
