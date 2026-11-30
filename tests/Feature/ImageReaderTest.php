<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ChatPurpose;
use App\Livewire\Panel\Clients\Form as ClientForm;
use App\Models\Bot;
use App\Models\Company;
use App\Models\Conversation;
use App\Models\ConversationCase;
use App\Models\Message;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\FakesBotProviders;
use Tests\TestCase;

/**
 * Pictures clients send are read by the model; an AnyDesk window gives its ID, which the bot writes under the picture.
 */
class ImageReaderTest extends TestCase
{
    use FakesBotProviders;
    use RefreshDatabase;

    private const GROUP = ['chat' => ['id' => -500, 'type' => 'group', 'title' => 'Korzinka support']];

    private const array PHOTO = [['file_id' => 'SHOT', 'file_unique_id' => 'u1', 'file_size' => 200_000]];

    private Bot $bot;

    private Company $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bot = Bot::factory()->withPublishedPrompt()->create(['username' => 'test_bot']);
        $this->client = Company::create(['workspace_id' => $this->bot->workspace_id, 'name' => 'Korzinka', 'read_images' => true]);
        Conversation::factory()->group()->create([
            'bot_id' => $this->bot->id, 'external_chat_id' => '-500', 'purpose' => ChatPurpose::Client, 'company_id' => $this->client->id,
        ]);
    }

    public function test_an_anydesk_window_gives_its_id_and_the_bot_writes_it_under_the_picture(): void
    {
        $this->fakeProviders([$this->claudeToolUse('describe_image', [
            'kind' => 'anydesk', 'anydesk_id' => '1 234 567 890', 'summary' => 'An AnyDesk window showing the address of this computer.',
        ])]);

        $this->postUpdate($this->bot, $this->photoUpdate(1))->assertNoContent();

        $request = $this->claudeRequests()[0];
        $this->assertSame(config('bots.vision.reader_model'), $request['model']);
        $this->assertSame('image', $request['messages'][0]['content'][0]['type']);
        $this->assertSame('base64', $request['messages'][0]['content'][0]['source']['type']);

        $this->assertSame(['AnyDesk ID: 1 234 567 890'], $this->telegramTexts());

        $picture = Message::where('role', 'user')->sole();
        $this->assertSame('1 234 567 890', $picture->imageBlocks()[0]['reading']['anydesk_id']);
        $this->assertSame('[photo: AnyDesk ID 1 234 567 890]', $picture->displayText(), 'The ticket and the agents see the ID as text.');

        // The line is a help for our engineer, not an answer to the client.
        $this->assertNull(ConversationCase::sole()->first_reply_at);

        // The same picture is never read twice.
        $this->postUpdate($this->bot, $this->telegramUpdate('Rahmat', 2, self::GROUP));
        $this->assertCount(1, $this->claudeRequests());
    }

    public function test_a_number_the_model_is_not_sure_of_is_dropped_and_other_pictures_get_a_description(): void
    {
        $this->fakeProviders([
            $this->claudeToolUse('describe_image', ['kind' => 'anydesk', 'anydesk_id' => '12 34', 'summary' => 'An AnyDesk window, the address is cut off.']),
            $this->claudeToolUse('describe_image', ['kind' => 'other', 'anydesk_id' => '123456789', 'summary' => 'A cash register screen with the error "Fiscal module not found".']),
        ]);

        $this->postUpdate($this->bot, $this->photoUpdate(1));
        $this->postUpdate($this->bot, $this->photoUpdate(2));

        $this->assertSame([], $this->telegramTexts(), 'No ID is better than a wrong one, and an ordinary picture is not an AnyDesk window.');

        [$cut, $error] = Message::where('role', 'user')->orderBy('id')->get()->all();
        $this->assertArrayNotHasKey('anydesk_id', $cut->imageBlocks()[0]['reading']);
        $this->assertSame('other', $error->imageBlocks()[0]['reading']['kind']);
        $this->assertSame('[photo: A cash register screen with the error "Fiscal module not found".]', $error->displayText());
    }

    public function test_a_payment_screenshot_gives_its_amount_and_date_and_the_bot_stays_quiet(): void
    {
        $this->fakeProviders([$this->claudeToolUse('describe_image', [
            'kind' => 'payment', 'payment_amount' => '1 500 000 UZS', 'payment_date' => '28.11.2026 14:05',
            'summary' => 'A payment receipt from a phone app.',
        ])]);

        $this->postUpdate($this->bot, $this->photoUpdate(1));

        $picture = Message::where('role', 'user')->sole();
        $this->assertSame('payment', $picture->imageBlocks()[0]['reading']['kind']);
        $this->assertSame('[photo: payment 1 500 000 UZS, 28.11.2026 14:05]', $picture->displayText());
        $this->assertSame([], $this->telegramTexts());
    }

    public function test_pictures_are_read_only_for_companies_switched_on_and_only_in_their_chats(): void
    {
        $this->fakeProviders([$this->claudeText('Not asked.')]);
        $this->client->update(['read_images' => false]);

        $this->postUpdate($this->bot, $this->photoUpdate(1));
        $this->assertSame([], $this->claudeRequests());
        $this->assertSame('[photo]', Message::sole()->displayText());

        // A private chat with no company, and one of our own groups.
        $this->client->update(['read_images' => true]);
        Conversation::factory()->group()->create(['bot_id' => $this->bot->id, 'external_chat_id' => '-900', 'purpose' => ChatPurpose::Operators, 'company_id' => $this->client->id]);
        $this->postUpdate($this->bot, $this->photoUpdate(2, ['chat' => ['id' => -900, 'type' => 'group', 'title' => 'RSG operators']]));
        $this->assertSame([], $this->claudeRequests());

        config(['bots.vision.enabled' => false]);
        $this->postUpdate($this->bot, $this->photoUpdate(3));
        $this->assertSame([], $this->claudeRequests(), 'Reading pictures can be switched off for the whole platform.');
    }

    public function test_with_reading_of_all_pictures_on_every_real_chat_is_described(): void
    {
        config(['bots.vision.read_all' => true]);
        $this->client->update(['read_images' => false]);
        $this->fakeProviders([
            $this->claudeToolUse('describe_image', ['kind' => 'other', 'summary' => 'A scale with a dark display.']),
            $this->claudeToolUse('describe_image', ['kind' => 'other', 'summary' => 'Three boxes of scanners on a shelf.']),
        ]);

        // A client that is not switched on, and one of our own groups with no client at all.
        $this->postUpdate($this->bot, $this->photoUpdate(1));
        Conversation::factory()->group()->create(['bot_id' => $this->bot->id, 'external_chat_id' => '-900', 'purpose' => ChatPurpose::Operators]);
        $this->postUpdate($this->bot, $this->photoUpdate(2, ['chat' => ['id' => -900, 'type' => 'group', 'title' => 'RSG operators']]));

        [$scale, $boxes] = Message::where('role', 'user')->orderBy('id')->get()->all();
        $this->assertSame('[photo: A scale with a dark display.]', $scale->displayText());
        $this->assertSame('[photo: Three boxes of scanners on a shelf.]', $boxes->displayText());
        $this->assertCount(2, $this->claudeRequests());

        config(['bots.vision.enabled' => false]);
        $this->postUpdate($this->bot, $this->photoUpdate(3));
        $this->assertCount(2, $this->claudeRequests(), 'The platform switch stops every reading.');
    }

    public function test_an_admin_switches_reading_on_in_the_company_form(): void
    {
        $this->client->update(['read_images' => false]);
        $admin = User::factory()->create();
        $admin->workspaces()->attach($this->bot->workspace_id, ['role' => 'admin']);
        $this->actingAs($admin);

        Livewire::test(ClientForm::class, ['company' => $this->client->uuid])
            ->assertSee('Read the pictures they send')
            ->assertSet('readImages', false)
            ->set('readImages', true)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertTrue($this->client->fresh()->read_images);
        $this->assertFalse(Company::create(['workspace_id' => $this->bot->workspace_id, 'name' => 'New one'])->fresh()->read_images, 'Off unless switched on.');
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function photoUpdate(int $updateId, array $overrides = self::GROUP): array
    {
        $update = $this->telegramUpdate('', $updateId, $overrides + ['photo' => self::PHOTO]);
        unset($update['message']['text']);

        return $update;
    }
}
