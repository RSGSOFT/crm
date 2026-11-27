<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ContactKind;
use App\Enums\MessageStatus;
use App\Livewire\Panel\Files\Index as FileIndex;
use App\Models\Bot;
use App\Models\Contact;
use App\Models\ConversationCase;
use App\Models\File;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\FakesBotProviders;
use Tests\TestCase;

class BotFilesTest extends TestCase
{
    use FakesBotProviders;
    use RefreshDatabase;

    private Bot $bot;

    protected function setUp(): void
    {
        parent::setUp();

        config(['app.locale' => 'uz']);
        $this->bot = Bot::factory()->withPublishedPrompt()->create();
        Contact::factory()->create(['bot_id' => $this->bot->id, 'external_id' => '42', 'kind' => ContactKind::Staff, 'language_code' => 'uz']);
        $this->fakeProviders([$this->claudeText('Здравствуйте!')]);
    }

    public function test_our_employee_adds_a_file_in_telegram_and_only_its_id_is_kept(): void
    {
        Storage::fake('local');

        $this->postUpdate($this->bot, $this->documentUpdate('/file Прайс-лист | Цены на 2026 год'))->assertNoContent();

        $file = File::sole();
        $this->assertSame('Прайс-лист', $file->name);
        $this->assertSame('Цены на 2026 год', $file->description);
        $this->assertSame('DOC-1', $file->telegram_file_id);
        $this->assertSame($this->bot->id, $file->bot_id);
        $this->assertSame(['Файл «Прайс-лист» сохранён. Теперь бот может отправлять его клиентам.'], $this->telegramTexts(), 'The answer is in the language of the sender.');

        $this->assertSame([], Storage::disk('local')->allFiles(), 'Nothing is stored on the server.');
        Http::assertNotSent(fn ($request): bool => str_contains($request->url(), '/getFile'));
        $this->assertSame([], $this->claudeRequests(), 'The model is not asked.');
        $this->assertSame(MessageStatus::Skipped, Message::sole()->status);
        $this->assertSame(0, ConversationCase::count(), 'Our employee adding a file is not a ticket.');
    }

    public function test_the_same_name_replaces_the_file_and_a_missing_name_comes_from_the_file(): void
    {
        $this->postUpdate($this->bot, $this->documentUpdate('/file Прайс-лист | Цены', 1));
        $this->postUpdate($this->bot, $this->documentUpdate('/file прайс-лист', 2, 'DOC-2'));

        $file = File::sole();
        $this->assertSame('DOC-2', $file->telegram_file_id);
        $this->assertSame('Цены', $file->description, 'The description stays when a new one is not given.');

        $this->postUpdate($this->bot, $this->documentUpdate('/file', 3, 'DOC-3'));

        $this->assertSame('DOC-3', File::where('name', 'price-2026')->sole()->telegram_file_id);
    }

    public function test_a_client_or_a_group_cannot_add_files(): void
    {
        $this->postUpdate($this->bot, $this->documentUpdate('/file Вирус', 1, 'DOC-X', from: 777));
        $this->postUpdate($this->bot, $this->documentUpdate('/file Групповой', 2, 'DOC-Y', chat: ['id' => -500, 'type' => 'group', 'title' => 'Support']));

        $this->assertSame(0, File::count());
        $this->assertStringContainsString('[file: price-2026.pdf]', json_encode($this->claudeRequests()[0]['messages'], JSON_UNESCAPED_UNICODE));
    }

    public function test_an_admin_renames_and_removes_a_file_and_the_ceo_only_looks(): void
    {
        $file = File::create(['workspace_id' => $this->bot->workspace_id, 'bot_id' => $this->bot->id, 'name' => 'Прайс', 'telegram_file_id' => 'DOC-1']);
        $foreign = File::create(['workspace_id' => Bot::factory()->create()->workspace_id, 'name' => 'Чужой', 'telegram_file_id' => 'DOC-9']);

        $this->actingAs($this->member('operator'));
        $this->get('/panel/files')->assertForbidden();
        Livewire::test(FileIndex::class)->assertForbidden();

        $this->actingAs($this->member('ceo'));
        $this->get('/panel/files')
            ->assertOk()
            ->assertSee('Прайс')
            ->assertSee('/file')
            ->assertDontSee('Чужой')
            ->assertDontSee('DOC-1')
            ->assertDontSee('wire:click="edit(', false)
            ->assertDontSee('wire:click="remove(', false);
        Livewire::test(FileIndex::class)->call('edit', $file->id)->assertForbidden();
        Livewire::test(FileIndex::class)->set('editing', $file->id)->set('editName', 'Взлом')->call('save')->assertForbidden();
        Livewire::test(FileIndex::class)->call('remove', $file->id)->assertForbidden();

        $this->assertSame('Прайс', $file->fresh()->name);

        $this->actingAs($this->member('admin'));
        Livewire::test(FileIndex::class)
            ->call('edit', $file->id)
            ->assertSet('editName', 'Прайс')
            ->set('editName', ' Прайс-лист ')
            ->set('editDescription', 'Цены')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSet('editing', null)
            ->assertSee('Прайс-лист');

        $this->assertSame(['Прайс-лист', 'Цены'], [$file->fresh()->name, $file->fresh()->description]);

        Livewire::test(FileIndex::class)->call('edit', $file->id)->set('editName', '')->call('save')->assertHasErrors(['editName']);
        Livewire::test(FileIndex::class)->call('edit', $file->id)->set('editDescription', '')->call('save')->assertHasNoErrors();
        $this->assertNull($file->fresh()->description, 'An empty description is stored as none.');

        // A file of another workspace does not exist for this person.
        Livewire::test(FileIndex::class)->call('edit', $foreign->id)->assertNotFound();
        Livewire::test(FileIndex::class)->call('remove', $foreign->id)->assertNotFound();
        Livewire::test(FileIndex::class)->set('search', 'нет такого')->assertSee('Mos fayl topilmadi.');

        Livewire::test(FileIndex::class)->call('remove', $file->id)->assertDontSee('Прайс-лист');

        $this->assertNull($file->fresh());
        $this->assertNotNull($foreign->fresh());
    }

    private function member(string $role): User
    {
        $user = User::factory()->create();
        $user->workspaces()->attach($this->bot->workspace_id, ['role' => $role]);

        return $user;
    }

    /**
     * @param  array<string, mixed>|null  $chat
     * @return array<string, mixed>
     */
    private function documentUpdate(string $caption, int $updateId = 1, string $fileId = 'DOC-1', int $from = 42, ?array $chat = null): array
    {
        $update = $this->telegramUpdate('', $updateId, [
            'caption' => $caption,
            'from' => ['id' => $from],
            'chat' => $chat ?? ['id' => $from, 'type' => 'private'],
            'document' => ['file_id' => $fileId, 'file_unique_id' => 'u-'.$fileId, 'file_name' => 'price-2026.pdf', 'mime_type' => 'application/pdf', 'file_size' => 120_000],
        ]);
        unset($update['message']['text']);

        return $update;
    }
}
