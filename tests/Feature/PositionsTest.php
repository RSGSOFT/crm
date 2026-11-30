<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Enums\ContactKind;
use App\Livewire\Panel\Employees\Form as EmployeeForm;
use App\Livewire\Panel\Employees\Index as EmployeeIndex;
use App\Livewire\Panel\Positions\Form as PositionForm;
use App\Models\Bot;
use App\Models\Contact;
use App\Models\Position;
use App\Models\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Support\FakesBotProviders;
use Tests\TestCase;

/**
 * Positions: the list of what our people do, kept by the workspace, with a description for the model
 * and a proposal the model makes when asked.
 */
class PositionsTest extends TestCase
{
    use FakesBotProviders;
    use RefreshDatabase;

    private Bot $bot;

    protected function setUp(): void
    {
        parent::setUp();

        $this->bot = Bot::factory()->withPublishedPrompt()->create();
    }

    public function test_the_list_starts_with_the_positions_we_have_and_an_operator_does_not_see_it(): void
    {
        $this->actingAs($this->member('head'));

        $this->get('/panel')->assertSee('Roles');
        $this->get('/panel/roles')->assertOk()
            ->assertSee('Head of service')->assertSee('Operator')->assertSee('Accountant')
            ->assertSee('Import manager')->assertSee('Delivery')->assertSee('Management')->assertSee('Administrator')
            ->assertSee('Full access')->assertSee('Tickets only');

        $this->assertSame(7, Position::where('workspace_id', $this->bot->workspace_id)->count());
        $this->assertSame(
            ['Administrator' => 'admin', 'Head of service' => 'head', 'Management' => 'ceo', 'Operator' => 'operator'],
            Position::whereNotNull('access')->orderBy('name')->get()->mapWithKeys(fn (Position $role): array => [$role->name => $role->access->value])->all(),
        );
        $this->assertSame(['Head of service', 'Operator'], Position::where('takes_tickets', true)->orderBy('name')->pluck('name')->all());

        // Opening the page again adds nothing.
        $this->get('/panel/roles')->assertOk();
        $this->assertSame(7, Position::count());

        $this->actingAs($this->member('operator'));
        $this->get('/panel')->assertDontSee('Roles');
        $this->get('/panel/roles')->assertForbidden();
        $this->get('/panel/roles/create')->assertForbidden();
    }

    public function test_the_head_makes_and_changes_a_position_and_the_ceo_only_reads(): void
    {
        $this->actingAs($this->member('head'));

        Livewire::test(PositionForm::class)
            ->set('name', '  Warehouse   keeper ')
            ->set('description', 'Keeps the stock of devices and spare parts.')
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('panel.positions.index'));

        $position = Position::where('name', 'Warehouse keeper')->sole();
        $this->assertSame($this->bot->workspace_id, $position->workspace_id);
        $this->assertFalse($position->takes_tickets);

        Livewire::test(PositionForm::class)->call('insertOutline')
            ->assertSet('description', fn (string $text): bool => str_contains($text, 'What they answer for:'));

        // Each starting position carries a sample description in the same four parts.
        foreach (Position::DEFAULTS as $default) {
            $this->assertStringContainsString('What they answer for:', $default['description']);
            $this->assertStringContainsString('What is not their work and who does it:', $default['description']);
        }

        // The same name twice is refused.
        Livewire::test(PositionForm::class)->set('name', 'Warehouse keeper')->call('save')->assertHasErrors('name');

        Livewire::test(PositionForm::class, ['position' => $position->id])
            ->set('takesTickets', true)
            ->set('isActive', false)
            ->call('save')
            ->assertHasNoErrors();
        $this->assertTrue($position->fresh()->takes_tickets);
        $this->assertFalse($position->fresh()->is_active);

        // A position of another workspace does not exist for this person.
        $foreign = Position::create(['workspace_id' => Bot::factory()->create()->workspace_id, 'name' => 'Foreign']);
        $this->get('/panel/roles/'.$foreign->id.'/edit')->assertNotFound();

        $this->actingAs($this->member('ceo'));
        $this->get('/panel/roles/'.$position->id.'/edit')->assertOk()->assertDontSee('Ask Claude to propose');
        Livewire::test(PositionForm::class, ['position' => $position->id])->set('name', 'Changed')->call('save')->assertForbidden();
        Livewire::test(PositionForm::class, ['position' => $position->id])->call('askClaude')->assertForbidden();
        $this->get('/panel/roles/create')->assertForbidden();
    }

    public function test_claude_proposes_a_description_and_nothing_changes_until_a_person_saves_it(): void
    {
        $position = Position::create(['workspace_id' => $this->bot->workspace_id, 'name' => 'Accountant', 'description' => 'Payments.']);
        Position::create(['workspace_id' => $this->bot->workspace_id, 'name' => 'Delivery']);
        $aziza = Contact::factory()->create(['bot_id' => $this->bot->id, 'kind' => ContactKind::Staff, 'position_id' => $position->id]);
        Profile::writeBrief(Profile::EMPLOYEE, $aziza->id, $this->bot->workspace_id, 'Sends invoices to Korzinka every Monday.');
        Profile::writeBrief(Profile::OUR_COMPANY, $this->bot->workspace_id, $this->bot->workspace_id, 'RSG sells and services retail equipment.');

        $this->fakeProviders([
            $this->claudeToolUse('propose_position_description', ['description' => 'Answers for invoices and payments. Delivery questions go to Delivery.']),
            $this->claudeText('I would rather talk.'),
        ]);
        $this->actingAs($this->member('admin'));

        $page = Livewire::test(PositionForm::class, ['position' => $position->id])
            ->set('description', 'Payments and invoices.')
            ->call('askClaude')
            ->assertSee('Answers for invoices and payments.');

        $request = $this->claudeRequests()[0];
        $material = $request['messages'][0]['content'];
        $material = is_array($material) ? (string) $material[0]['text'] : (string) $material;
        $this->assertSame(config('bots.positions.model'), $request['model']);
        $this->assertStringContainsString('Position: Accountant', $material);
        $this->assertStringContainsString('Other positions: Delivery', $material);
        $this->assertStringContainsString('Payments and invoices.', $material, 'The model reads what is on the screen now.');
        $this->assertStringContainsString('RSG sells and services retail equipment.', $material);
        $this->assertStringContainsString('Sends invoices to Korzinka every Monday.', $material);

        // The proposal is kept apart; the description of the position is still what a person saved.
        $this->assertSame('Payments.', $position->fresh()->description);
        $this->assertSame('Answers for invoices and payments. Delivery questions go to Delivery.', $position->fresh()->proposal);

        $page->call('useProposal')
            ->assertSet('description', 'Answers for invoices and payments. Delivery questions go to Delivery.')
            ->call('save');
        $this->assertSame('Answers for invoices and payments. Delivery questions go to Delivery.', $position->fresh()->description);

        // A model that gives nothing: the person is told, the last proposal stays.
        Livewire::test(PositionForm::class, ['position' => $position->id])->call('askClaude')->assertSee('Claude did not answer.');
        $this->assertNotNull($position->fresh()->proposal);
    }

    public function test_a_position_is_set_on_the_employee_card(): void
    {
        $position = Position::create(['workspace_id' => $this->bot->workspace_id, 'name' => 'Delivery']);
        $foreign = Position::create(['workspace_id' => Bot::factory()->create()->workspace_id, 'name' => 'Foreign']);
        $employee = Contact::factory()->create(['bot_id' => $this->bot->id, 'kind' => ContactKind::Staff, 'first_name' => 'Bobur']);

        $this->actingAs($this->member('head'));

        Livewire::test(EmployeeForm::class, ['contact' => $employee->id])->set('position', (string) $position->id)->call('save')->assertHasNoErrors();
        $this->assertSame($position->id, $employee->fresh()->position_id);
        $this->get('/panel/employees')->assertOk()->assertSee('Delivery');

        Livewire::test(EmployeeForm::class, ['contact' => $employee->id])->set('position', (string) $foreign->id)->call('save')->assertHasErrors('position');
        $this->assertSame($position->id, $employee->fresh()->position_id);

        Livewire::test(EmployeeForm::class, ['contact' => $employee->id])->set('position', '')->call('save')->assertHasNoErrors();
        $this->assertNull($employee->fresh()->position_id);
    }

    public function test_a_position_is_set_straight_from_the_list_of_employees(): void
    {
        $delivery = Position::create(['workspace_id' => $this->bot->workspace_id, 'name' => 'Delivery']);
        $old = Position::create(['workspace_id' => $this->bot->workspace_id, 'name' => 'Old one', 'is_active' => false]);
        $foreign = Position::create(['workspace_id' => Bot::factory()->create()->workspace_id, 'name' => 'Foreign']);
        $employee = Contact::factory()->create(['bot_id' => $this->bot->id, 'kind' => ContactKind::Staff]);
        $boss = Contact::factory()->create(['bot_id' => $this->bot->id, 'kind' => ContactKind::Management]);
        $client = Contact::factory()->create(['bot_id' => $this->bot->id, 'kind' => ContactKind::Client]);

        $this->actingAs($this->member('head'));

        Livewire::test(EmployeeIndex::class)->call('setPosition', $employee->id, (string) $delivery->id)->assertSee('the role is saved');
        $this->assertSame($delivery->id, $employee->fresh()->position_id);

        // Not ours, another workspace's position, one switched off, and the people above the head: refused.
        Livewire::test(EmployeeIndex::class)->call('setPosition', $client->id, (string) $delivery->id)->assertNotFound();
        Livewire::test(EmployeeIndex::class)->call('setPosition', $employee->id, (string) $foreign->id)->assertNotFound();
        Livewire::test(EmployeeIndex::class)->call('setPosition', $employee->id, (string) $old->id)->assertNotFound();
        Livewire::test(EmployeeIndex::class)->call('setPosition', $boss->id, (string) $delivery->id)->assertForbidden();
        $this->assertSame($delivery->id, $employee->fresh()->position_id);
        $this->assertNull($boss->fresh()->position_id);

        Livewire::test(EmployeeIndex::class)->call('setPosition', $employee->id, '');
        $this->assertNull($employee->fresh()->position_id);

        // The CEO reads the list and changes nothing.
        $this->actingAs($this->member('ceo'));
        Livewire::test(EmployeeIndex::class)->call('setPosition', $employee->id, (string) $delivery->id)->assertForbidden();
    }

    public function test_only_an_admin_sets_what_a_role_opens_and_logins_follow_it_at_once(): void
    {
        $role = Position::create(['workspace_id' => $this->bot->workspace_id, 'name' => 'Warehouse keeper']);
        $employee = Contact::factory()->withLogin('operator')->create(['bot_id' => $this->bot->id, 'kind' => ContactKind::Staff, 'position_id' => $role->id]);
        $login = $employee->fresh()->user;

        // The head of service edits the description but never the access: that would be giving oneself rights.
        $this->actingAs($this->member('head'));
        Livewire::test(PositionForm::class, ['position' => $role->id])->set('description', 'Keeps the stock.')->call('save')->assertHasNoErrors();
        Livewire::test(PositionForm::class, ['position' => $role->id])->set('access', 'admin')->call('save')->assertHasErrors('access');
        Livewire::test(PositionForm::class)->set('name', 'My own role')->set('access', 'admin')->call('save')->assertHasErrors('access');
        $this->assertNull($role->fresh()->access);
        $this->assertSame(0, Position::where('name', 'My own role')->count());

        $admin = $this->member('admin');
        $this->actingAs($admin);

        Livewire::test(PositionForm::class, ['position' => $role->id])->set('access', 'nonsense')->call('save')->assertHasErrors('access');

        // The role now opens the whole Service menu: so does the login of everyone who has it.
        Livewire::test(PositionForm::class, ['position' => $role->id])->set('access', 'head')->call('save')->assertHasNoErrors();
        $this->assertSame('head', $login->fresh()->role($this->bot->workspace_id)?->value);

        // And nothing at all: the panel closes for them.
        Livewire::test(PositionForm::class, ['position' => $role->id])->set('access', '')->call('save')->assertHasNoErrors();
        $this->assertFalse($login->fresh()->canOpenPanel());

        // An admin does not close the panel for themselves through their own role.
        $own = Position::create(['workspace_id' => $this->bot->workspace_id, 'name' => 'Administrator', 'access' => 'admin']);
        Contact::factory()->create(['bot_id' => $this->bot->id, 'kind' => ContactKind::Staff, 'position_id' => $own->id, 'user_id' => $admin->id]);
        Livewire::test(PositionForm::class, ['position' => $own->id])->set('access', 'operator')->call('save')->assertHasErrors('access');
        $this->assertSame('admin', $admin->fresh()->role($this->bot->workspace_id)?->value);
    }

    private function member(string $role): User
    {
        $user = User::factory()->create();
        $user->workspaces()->attach($this->bot->workspace_id, ['role' => $role]);

        return $user;
    }
}
