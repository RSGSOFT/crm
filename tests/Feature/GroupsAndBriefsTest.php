<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Crm\ClientEquipment;
use App\Enums\ChatPurpose;
use App\Enums\ContactKind;
use App\Livewire\Panel\Clients\Form as ClientForm;
use App\Livewire\Panel\Groups\Form as GroupForm;
use App\Livewire\Panel\Settings\OurCompany;
use App\Models\Bot;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Our own groups and the descriptions an admin writes for the model: of a group, of a client, of our company.
 */
class GroupsAndBriefsTest extends TestCase
{
    use RefreshDatabase;

    private Bot $bot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bot = Bot::factory()->withPublishedPrompt()->create(['username' => 'test_bot']);
    }

    public function test_our_groups_are_listed_and_an_admin_describes_one(): void
    {
        $group = $this->chat('-900', 'RSG operators', ChatPurpose::Operators);
        $this->chat('-500', 'Korzinka support', ChatPurpose::Client);
        $this->chat('-700', 'Brand new', ChatPurpose::New);
        $foreign = Conversation::factory()->group()->create(['title' => 'Foreign operators', 'purpose' => ChatPurpose::Operators]);
        $employee = Contact::factory()->create(['bot_id' => $this->bot->id, 'first_name' => 'Aziz', 'kind' => ContactKind::Staff]);
        $stranger = Contact::factory()->create(['first_name' => 'Stranger', 'kind' => ContactKind::Staff]);

        $this->actingAs($this->member('admin'));
        $this->get('/panel/groups')
            ->assertOk()
            ->assertSee('RSG operators')
            ->assertSee('Not described yet')
            ->assertDontSee('Korzinka support')
            ->assertDontSee('Brand new')
            ->assertDontSee('Foreign operators');
        $this->get('/panel')->assertSee('RSG groups')->assertSee('Our company');

        Livewire::test(GroupForm::class, ['chat' => $group->id])
            ->assertSet('purpose', 'operators')
            ->call('insertOutline')
            ->assertSet('brief', fn (string $brief): bool => str_contains($brief, 'Aim of the group:'))
            ->set('displayName', 'Operators')
            ->set('responsible', (string) $stranger->id)
            ->call('save')
            ->assertHasErrors('responsible')
            ->set('responsible', (string) $employee->id)
            ->set('purpose', 'client')
            ->call('save')
            ->assertHasErrors('purpose')
            ->set('purpose', 'management')
            ->set('brief', 'Aim: daily service work. Aziz assigns field trips.')
            ->call('save')
            ->assertHasNoErrors();

        $group->refresh();
        $this->assertSame('Operators', $group->display_name);
        $this->assertSame(ChatPurpose::Management, $group->purpose);
        $this->assertSame($employee->id, $group->responsible_contact_id);
        $this->assertSame('Aim: daily service work. Aziz assigns field trips.', Profile::briefOf(Profile::GROUP, $group->id));

        $this->get('/panel/groups')->assertSee('Operators')->assertSee('Aziz')->assertSee('Aim: daily service work.')->assertDontSee('Not described yet');

        Livewire::test(GroupForm::class, ['chat' => $foreign->id])->assertNotFound();
        $this->get('/panel/groups/'.$this->chat('-501', 'A client group', ChatPurpose::Client)->id.'/edit')->assertNotFound();
    }

    public function test_the_ceo_reads_the_groups_and_an_operator_does_not_see_them(): void
    {
        $group = $this->chat('-900', 'RSG operators', ChatPurpose::Operators);

        $this->actingAs($this->member('ceo'));
        $this->get('/panel/groups')->assertOk()->assertSee('RSG operators')->assertDontSee('Edit');
        $this->get('/panel/groups/'.$group->id.'/edit')->assertForbidden();
        $this->get('/panel/settings/company')->assertForbidden();

        $this->actingAs($this->member('operator'));
        $this->get('/panel/groups')->assertForbidden();
        $this->get('/panel')->assertDontSee('RSG groups')->assertDontSee('Our company');
    }

    public function test_an_admin_describes_our_company_and_a_client_and_the_ticket_agent_reads_the_client(): void
    {
        $this->actingAs($this->member('admin'));

        Livewire::test(OurCompany::class)
            ->call('insertOutline')
            ->assertSet('brief', fn (string $brief): bool => str_contains($brief, 'What our company does:'))
            ->set('brief', 'RSG sells and services retail equipment in Uzbekistan.')
            ->call('save')
            ->assertHasNoErrors()
            ->assertSee('Saved');

        $this->assertSame('RSG sells and services retail equipment in Uzbekistan.', Profile::briefOf(Profile::OUR_COMPANY, $this->bot->workspace_id));
        $this->get('/panel/settings/company')->assertOk()->assertSee('RSG sells and services retail equipment');

        Livewire::test(ClientForm::class)
            ->set('name', 'Korzinka')
            ->call('insertOutline')
            ->assertSet('brief', fn (string $brief): bool => str_contains($brief, 'What the company does:'))
            ->set('brief', 'A supermarket chain with 90 shops. Scales at the fruit section matter most.')
            ->call('save')
            ->assertHasNoErrors();

        $client = Company::where('name', 'Korzinka')->sole();
        $this->assertSame('A supermarket chain with 90 shops. Scales at the fruit section matter most.', Profile::briefOf(Profile::COMPANY, $client->id));
        $this->assertSame(
            "<about_client>\nA supermarket chain with 90 shops. Scales at the fruit section matter most.\n</about_client>\n\n",
            ClientEquipment::context($client->id),
        );
        $this->assertSame('', ClientEquipment::context(null));

        Livewire::test(ClientForm::class, ['company' => $client->uuid])
            ->assertSet('brief', 'A supermarket chain with 90 shops. Scales at the fruit section matter most.')
            ->set('brief', '   ')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame('', Profile::briefOf(Profile::COMPANY, $client->id), 'An emptied description is cleared.');
    }

    private function chat(string $chatId, string $title, ChatPurpose $purpose): Conversation
    {
        return Conversation::factory()->group()->create(['bot_id' => $this->bot->id, 'external_chat_id' => $chatId, 'title' => $title, 'purpose' => $purpose]);
    }

    private function member(string $role): User
    {
        $user = User::factory()->create();
        $user->workspaces()->attach($this->bot->workspace_id, ['role' => $role]);

        return $user;
    }
}
