<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Crm\EmployeeNotes;
use App\Enums\ChatPurpose;
use App\Enums\ContactKind;
use App\Livewire\Panel\Employees\Form as EmployeeForm;
use App\Livewire\Panel\Employees\Index as EmployeeIndex;
use App\Models\Bot;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Message;
use App\Models\Position;
use App\Models\Profile;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\Support\FakesBotProviders;
use Tests\TestCase;

/**
 * Our employees: the head-of-service role, the card of an employee (description, access to the panel)
 * and the note the model writes about each of them every evening.
 */
class EmployeesTest extends TestCase
{
    use FakesBotProviders;
    use RefreshDatabase;

    private Bot $bot;

    private Contact $aziz;

    protected function setUp(): void
    {
        parent::setUp();

        config(['bots.timezone' => 'Asia/Tashkent', 'bots.employees.note_language' => 'ru']);

        $this->bot = Bot::factory()->withPublishedPrompt()->create(['username' => 'test_bot']);
        $this->aziz = Contact::factory()->create(['bot_id' => $this->bot->id, 'first_name' => 'Aziz', 'last_name' => '', 'kind' => ContactKind::Staff]);
    }

    public function test_the_head_of_service_manages_the_service_menu_and_nothing_else(): void
    {
        $this->actingAs($this->member('head'));

        $this->get('/panel')
            ->assertOk()
            ->assertSee('Employees')
            ->assertSee('RSG groups')
            ->assertDontSee('Knowledge')
            ->assertDontSee('Telegram webhook');

        $this->get('/panel/employees')->assertOk()->assertSee('Aziz')->assertSee('no access');
        $this->get('/panel/clients/create')->assertOk();
        $this->get('/panel/groups')->assertOk();
        $this->get('/panel/bots')->assertForbidden();
        $this->get('/panel/settings/webhook')->assertForbidden();
        $this->get('/panel/settings/company')->assertForbidden();

        // An operator has no business with the cards of colleagues.
        $this->actingAs($this->member('operator'));
        $this->get('/panel')->assertDontSee('Employees');
        $this->get('/panel/employees')->assertForbidden();
        $this->get('/panel/employees/'.$this->aziz->id)->assertForbidden();
    }

    public function test_the_head_describes_an_employee_and_the_ceo_only_reads(): void
    {
        $stranger = Contact::factory()->create(['first_name' => 'Stranger', 'kind' => ContactKind::Staff]);
        $client = Contact::factory()->create(['bot_id' => $this->bot->id, 'first_name' => 'Client person']);

        $this->actingAs($this->member('head'));

        Livewire::test(EmployeeForm::class, ['contact' => $this->aziz->id])
            ->call('insertOutline')
            ->assertSet('brief', fn (string $brief): bool => str_contains($brief, 'What they are responsible for:'))
            ->set('brief', 'Senior engineer. Answers for cash registers at Korzinka.')
            ->call('save')
            ->assertHasNoErrors()
            // Access to the panel is given by an admin only.
            ->set('email', 'aziz@example.test')
            ->call('saveAccess')
            ->assertForbidden();

        $this->assertSame('Senior engineer. Answers for cash registers at Korzinka.', Profile::briefOf(Profile::EMPLOYEE, $this->aziz->id));
        $this->assertNull($this->aziz->fresh()->user_id);

        // Not an employee, and an employee of another workspace: no card.
        $this->get('/panel/employees/'.$client->id)->assertNotFound();
        $this->get('/panel/employees/'.$stranger->id)->assertNotFound();

        $this->actingAs($this->member('ceo'));
        $this->get('/panel/employees/'.$this->aziz->id)->assertOk()->assertSee('Senior engineer.')->assertDontSee('Give access');
        Livewire::test(EmployeeForm::class, ['contact' => $this->aziz->id])->set('brief', 'Changed')->call('save')->assertForbidden();
    }

    public function test_our_management_is_one_of_us_has_a_card_and_gets_no_note_from_the_model(): void
    {
        $boss = Contact::factory()->create(['bot_id' => $this->bot->id, 'first_name' => 'Botir', 'last_name' => '', 'kind' => ContactKind::Management]);

        $this->assertTrue($boss->isStaff());
        $this->assertTrue($boss->isManagement());
        $this->assertFalse($this->aziz->isManagement());

        // The head of service sees the card but does not describe the people above them.
        $this->actingAs($this->member('head'));
        $this->get('/panel/employees')->assertOk()->assertSee('Botir')->assertSee('Our management');
        $this->get('/panel/employees/'.$boss->id)->assertOk()->assertDontSee('AI note');
        Livewire::test(EmployeeForm::class, ['contact' => $boss->id])->set('brief', 'Changed')->call('save')->assertForbidden();

        $this->actingAs($this->member('admin'));
        Livewire::test(EmployeeForm::class, ['contact' => $boss->id])->set('brief', 'Owner of the company.')->call('save')->assertHasNoErrors();
        $this->assertSame('Owner of the company.', Profile::briefOf(Profile::EMPLOYEE, $boss->id));

        // The evening note is about service employees only.
        $chat = Conversation::factory()->group()->create(['bot_id' => $this->bot->id, 'purpose' => ChatPurpose::Management]);
        $this->travelTo(CarbonImmutable::parse('2026-11-30 12:00', 'Asia/Tashkent'));
        Message::factory()->text('Weekly plan')->create(['conversation_id' => $chat->id, 'contact_id' => $boss->id]);
        $this->travelTo(CarbonImmutable::parse('2026-11-30 21:00', 'Asia/Tashkent'));
        $this->fakeProviders([$this->claudeToolUse('write_employee_note', ['note' => 'About the boss.'])]);

        $this->assertSame(0, app(EmployeeNotes::class)->writeDue());
        $this->assertSame([], $this->claudeRequests());
        $this->assertNull(Profile::where('subject_type', Profile::EMPLOYEE)->where('subject_id', $boss->id)->value('portrait'));
    }

    public function test_an_admin_gives_an_employee_a_login_and_its_access_follows_the_role(): void
    {
        $admin = $this->member('admin');
        $this->actingAs($admin);
        $head = $this->role('Head of service', 'head');
        $operator = $this->role('Operator', 'operator');
        $delivery = $this->role('Delivery', null);

        // No role, or a role that opens nothing: no login is made.
        Livewire::test(EmployeeForm::class, ['contact' => $this->aziz->id])->set('email', 'aziz@example.test')->call('saveAccess')->assertHasErrors('email');
        $this->aziz->update(['position_id' => $delivery->id]);
        Livewire::test(EmployeeForm::class, ['contact' => $this->aziz->id])->set('email', 'aziz@example.test')->call('saveAccess')->assertHasErrors('email');
        $this->assertSame(0, User::where('email', 'aziz@example.test')->count());

        $card = Livewire::test(EmployeeForm::class, ['contact' => $this->aziz->id])
            ->set('position', (string) $head->id)
            ->call('save')
            ->assertHasNoErrors()
            ->set('email', 'not an email')
            ->call('saveAccess')
            ->assertHasErrors('email')
            ->set('email', 'Aziz@Example.test')
            ->call('saveAccess')
            ->assertHasNoErrors()
            ->assertSet('newPassword', fn (?string $password): bool => is_string($password) && strlen($password) === 14);

        $user = User::where('email', 'aziz@example.test')->sole();
        $this->assertSame($user->id, $this->aziz->fresh()->user_id);
        $this->assertSame('Aziz', $user->name);
        $this->assertSame('head', $user->role($this->bot->workspace_id)?->value);
        $this->assertTrue(Hash::check($card->get('newPassword'), $user->password), 'The password shown is the one that works.');
        $this->assertFalse($user->is_platform_admin);

        // Another role: the login opens what the new role says; the password is not made again.
        Livewire::test(EmployeeForm::class, ['contact' => $this->aziz->id])->set('position', (string) $operator->id)->call('save')->assertHasNoErrors();
        $this->assertSame('operator', $user->fresh()->role($this->bot->workspace_id)?->value);

        // A role that opens nothing closes the panel for the login, and it stays the employee's login.
        Livewire::test(EmployeeForm::class, ['contact' => $this->aziz->id])->set('position', (string) $delivery->id)->call('save')->assertHasNoErrors();
        $this->assertFalse($user->fresh()->canOpenPanel());
        $this->assertSame($user->id, $this->aziz->fresh()->user_id);
        Livewire::test(EmployeeForm::class, ['contact' => $this->aziz->id])->set('position', (string) $operator->id)->call('save')->assertHasNoErrors();
        $this->assertSame('operator', $user->fresh()->role($this->bot->workspace_id)?->value);

        $card = Livewire::test(EmployeeForm::class, ['contact' => $this->aziz->id])->call('resetPassword');
        $this->assertTrue(Hash::check($card->get('newPassword'), $user->fresh()->password));

        // The same login cannot be given to a second employee.
        $bob = Contact::factory()->create(['bot_id' => $this->bot->id, 'first_name' => 'Bob', 'kind' => ContactKind::Staff, 'position_id' => $operator->id]);
        Livewire::test(EmployeeForm::class, ['contact' => $bob->id])->set('email', 'aziz@example.test')->call('saveAccess')->assertHasErrors('email');

        $card->call('removeAccess');
        $this->assertNull($this->aziz->fresh()->user_id);
        $this->assertFalse($user->fresh()->canOpenPanel());

        // An admin's own card: neither the access nor the login can be taken from oneself.
        $this->aziz->update(['user_id' => $admin->id, 'position_id' => $this->role('Administrator', 'admin')->id]);
        Livewire::test(EmployeeForm::class, ['contact' => $this->aziz->id])
            ->set('position', (string) $operator->id)->call('save')->assertHasErrors('position')
            ->call('removeAccess')->assertHasErrors('email');
        $this->assertSame('admin', $admin->fresh()->role($this->bot->workspace_id)?->value);
    }

    public function test_an_admin_gives_access_from_the_list_with_an_email_and_a_password_they_choose(): void
    {
        $admin = $this->member('admin');
        $this->actingAs($admin);
        $operator = $this->role('Operator', 'operator');

        $this->get('/panel/employees')->assertOk()->assertSee('Give access');

        // Without a role that opens the CRM there is nothing to give.
        Livewire::test(EmployeeIndex::class)->call('openAccess', $this->aziz->id)
            ->set('accessEmail', 'aziz@example.test')->set('accessPassword', 'chosen-by-admin-1')->call('saveAccess')->assertHasErrors('accessEmail');
        $this->assertNull($this->aziz->fresh()->user_id);

        Livewire::test(EmployeeIndex::class)->call('setPosition', $this->aziz->id, (string) $operator->id);

        // A new login needs a password, and a short one is refused.
        Livewire::test(EmployeeIndex::class)
            ->call('openAccess', $this->aziz->id)
            ->assertSee('Access to the CRM: Aziz')
            ->assertSee('Tickets only')
            ->set('accessEmail', ' Aziz@Example.test ')
            ->call('saveAccess')
            ->assertHasErrors('accessPassword')
            ->set('accessPassword', 'short')
            ->call('saveAccess')
            ->assertHasErrors('accessPassword')
            ->set('accessPassword', 'chosen-by-admin-1')
            ->call('saveAccess')
            ->assertHasNoErrors()
            ->assertSet('accessFor', null)
            ->assertSet('accessPassword', '')
            ->assertSee('access saved');

        $user = User::where('email', 'aziz@example.test')->sole();
        $this->assertTrue(Hash::check('chosen-by-admin-1', $user->password));
        $this->assertSame($user->id, $this->aziz->fresh()->user_id);
        $this->assertSame('operator', $user->role($this->bot->workspace_id)?->value);

        // Another role chosen in the row: the login opens what it says, the password stays.
        $head = $this->role('Head of service', 'head');
        Livewire::test(EmployeeIndex::class)->call('setPosition', $this->aziz->id, (string) $head->id)->assertSee('the role is saved');
        $this->assertSame('head', $user->fresh()->role($this->bot->workspace_id)?->value);
        $this->assertTrue(Hash::check('chosen-by-admin-1', $user->fresh()->password));

        Livewire::test(EmployeeIndex::class)->call('openAccess', $this->aziz->id)->set('accessPassword', 'another-one-22')->call('saveAccess')->assertHasNoErrors();
        $this->assertTrue(Hash::check('another-one-22', $user->fresh()->password));

        // One login is one employee.
        $bob = Contact::factory()->create(['bot_id' => $this->bot->id, 'first_name' => 'Bob', 'kind' => ContactKind::Staff, 'position_id' => $operator->id]);
        Livewire::test(EmployeeIndex::class)->call('openAccess', $bob->id)
            ->set('accessEmail', 'aziz@example.test')->set('accessPassword', 'whatever-123')->call('saveAccess')->assertHasErrors('accessEmail');
        $this->assertNull($bob->fresh()->user_id);

        // The head of service: no access window, and no role with another access for a person who has a login.
        $this->actingAs($this->member('head'));
        $this->get('/panel/employees')->assertOk()->assertDontSee('Give access');
        Livewire::test(EmployeeIndex::class)->call('openAccess', $bob->id)->assertForbidden();
        Livewire::test(EmployeeIndex::class)->call('setPosition', $this->aziz->id, (string) $this->role('Administrator', 'admin')->id)->assertSee('Only an admin');
        $this->assertSame('head', $user->fresh()->role($this->bot->workspace_id)?->value);
        $this->assertSame($head->id, $this->aziz->fresh()->position_id);

        // A person without a login gets any role from the head: nothing opens until an admin gives a login.
        Livewire::test(EmployeeIndex::class)->call('setPosition', $bob->id, (string) $head->id)->assertSee('the role is saved');
        $this->assertSame($head->id, $bob->fresh()->position_id);
    }

    public function test_every_evening_the_model_writes_the_note_again_from_new_conversations(): void
    {
        $chat = Conversation::factory()->group()->create(['bot_id' => $this->bot->id, 'title' => 'Korzinka support', 'purpose' => ChatPurpose::Client]);
        $customer = Contact::factory()->create(['bot_id' => $this->bot->id, 'first_name' => 'Dilnoza']);
        Profile::writeBrief(Profile::EMPLOYEE, $this->aziz->id, $this->bot->workspace_id, 'Senior engineer.');

        $this->travelTo(CarbonImmutable::parse('2026-11-30 10:00', 'Asia/Tashkent'));
        Message::factory()->text('Kassa chek chiqarmayapti')->create(['conversation_id' => $chat->id, 'contact_id' => $customer->id]);
        Message::factory()->text('Printerni qayta yoqing, 10 daqiqada qo‘ng‘iroq qilaman')->create(['conversation_id' => $chat->id, 'contact_id' => $this->aziz->id]);

        $this->fakeProviders([
            $this->claudeToolUse('write_employee_note', ['note' => '30.11: helped Korzinka with a receipt printer.']),
            $this->claudeToolUse('write_employee_note', ['note' => '30.11: receipt printer. 01.12: scales at Korzinka.']),
        ]);
        $notes = app(EmployeeNotes::class);

        // During the day nothing is written.
        $this->travelTo(CarbonImmutable::parse('2026-11-30 19:59', 'Asia/Tashkent'));
        $this->assertSame(0, $notes->writeDue());
        $this->assertSame([], $this->claudeRequests());

        $this->travelTo(CarbonImmutable::parse('2026-11-30 20:00', 'Asia/Tashkent'));
        $this->assertSame(1, $notes->writeDue());

        $request = $this->claudeRequests()[0];
        $material = $request['messages'][0]['content'];
        $material = is_array($material) ? (string) $material[0]['text'] : (string) $material;
        $this->assertSame(config('bots.employees.note_model'), $request['model']);
        $this->assertStringContainsString('Employee: Aziz', $material);
        $this->assertStringContainsString('Write the note in: Russian', $material);
        $this->assertStringContainsString('Senior engineer.', $material);
        $this->assertStringContainsString('<chat name="Korzinka support" kind="client">', $material);
        $this->assertStringContainsString('from="customer">Kassa chek chiqarmayapti', $material);
        $this->assertStringContainsString('from="employee">Printerni qayta yoqing', $material);
        $this->assertStringContainsString('<message at="2026-11-30 10:00"', $material);

        $profile = Profile::where('subject_type', Profile::EMPLOYEE)->where('subject_id', $this->aziz->id)->sole();
        $this->assertSame('30.11: helped Korzinka with a receipt printer.', $profile->portrait);
        $this->assertSame('Senior engineer.', $profile->brief, 'What a person wrote is never touched.');

        // Once an evening, however many times the scheduler comes back.
        Message::factory()->text('Yana bir savol')->create(['conversation_id' => $chat->id, 'contact_id' => $this->aziz->id]);
        $this->travelTo(CarbonImmutable::parse('2026-11-30 20:05', 'Asia/Tashkent'));
        $this->assertSame(0, $notes->writeDue());
        $this->assertCount(1, $this->claudeRequests());

        // The next evening: the previous note and only the new messages.
        $this->travelTo(CarbonImmutable::parse('2026-12-01 15:00', 'Asia/Tashkent'));
        Message::factory()->text('Tarozi sozlandi')->create(['conversation_id' => $chat->id, 'contact_id' => $this->aziz->id]);
        $this->travelTo(CarbonImmutable::parse('2026-12-01 20:01', 'Asia/Tashkent'));
        $this->assertSame(1, $notes->writeDue());

        $second = $this->claudeRequests()[1]['messages'][0]['content'];
        $second = is_array($second) ? (string) $second[0]['text'] : (string) $second;
        $this->assertStringContainsString('30.11: helped Korzinka with a receipt printer.', $second);
        $this->assertStringContainsString('Tarozi sozlandi', $second);
        $this->assertSame('30.11: receipt printer. 01.12: scales at Korzinka.', $profile->fresh()->portrait);

        // A day without a word from the employee costs nothing.
        $this->travelTo(CarbonImmutable::parse('2026-12-02 20:30', 'Asia/Tashkent'));
        $this->assertSame(0, $notes->writeDue());
        $this->assertCount(2, $this->claudeRequests());

        $this->actingAs($this->member('ceo'));
        $this->get('/panel/employees/'.$this->aziz->id)->assertOk()->assertSee('30.11: receipt printer. 01.12: scales at Korzinka.');
    }

    public function test_a_failing_model_is_asked_about_a_person_three_times_an_evening_at_most_and_notes_can_be_switched_off(): void
    {
        $chat = Conversation::factory()->group()->create(['bot_id' => $this->bot->id, 'purpose' => ChatPurpose::Operators]);
        $this->travelTo(CarbonImmutable::parse('2026-11-30 12:00', 'Asia/Tashkent'));
        Message::factory()->text('Ertaga Makroga boraman')->create(['conversation_id' => $chat->id, 'contact_id' => $this->aziz->id]);
        $this->travelTo(CarbonImmutable::parse('2026-11-30 20:10', 'Asia/Tashkent'));

        config(['bots.employees.notes' => false]);
        $this->fakeProviders(array_fill(0, 5, $this->claudeText('I would rather talk.')));
        $notes = app(EmployeeNotes::class);
        $this->assertSame(0, $notes->writeDue());
        $this->assertSame([], $this->claudeRequests());

        config(['bots.employees.notes' => true]);

        for ($run = 0; $run < 5; $run++) {
            $this->assertSame(0, $notes->writeDue());
        }

        $this->assertCount(3, $this->claudeRequests());
        $this->assertNull(Profile::where('subject_type', Profile::EMPLOYEE)->value('portrait'));
    }

    private function role(string $name, ?string $access): Position
    {
        return Position::firstOrCreate(['workspace_id' => $this->bot->workspace_id, 'name' => $name], ['access' => $access, 'takes_tickets' => in_array($access, ['head', 'operator'], true)]);
    }

    private function member(string $role): User
    {
        $user = User::factory()->create();
        $user->workspaces()->attach($this->bot->workspace_id, ['role' => $role]);

        return $user;
    }
}
