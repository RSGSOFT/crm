<?php

use App\Http\Middleware\DevAutoLogin;
use App\Http\Middleware\EnsurePanelAccess;
use App\Http\Middleware\SetLocale;
use App\Livewire\Panel\Bots\Index as BotIndex;
use App\Livewire\Panel\Bots\Settings as BotSettings;
use App\Livewire\Panel\Bots\Teach as BotTeach;
use App\Livewire\Panel\Bots\TestChat as BotTestChat;
use App\Livewire\Panel\Chats\Index as ChatIndex;
use App\Livewire\Panel\Chats\Show as ChatShow;
use App\Livewire\Panel\Checks\Index as CheckIndex;
use App\Livewire\Panel\Checks\Show as CheckShow;
use App\Livewire\Panel\Clients\Form as ClientForm;
use App\Livewire\Panel\Clients\Index as ClientIndex;
use App\Livewire\Panel\Contacts\Index as ContactIndex;
use App\Livewire\Panel\Dashboard;
use App\Livewire\Panel\Employees\Form as EmployeeForm;
use App\Livewire\Panel\Employees\Index as EmployeeIndex;
use App\Livewire\Panel\Files\Index as FileIndex;
use App\Livewire\Panel\Groups\Form as GroupForm;
use App\Livewire\Panel\Groups\Index as GroupIndex;
use App\Livewire\Panel\Knowledge\Form as KnowledgeForm;
use App\Livewire\Panel\Knowledge\Index as KnowledgeIndex;
use App\Livewire\Panel\Login;
use App\Livewire\Panel\Positions\Form as PositionForm;
use App\Livewire\Panel\Positions\Index as PositionIndex;
use App\Livewire\Panel\Products\Index as ProductIndex;
use App\Livewire\Panel\Questions\Form as QuestionForm;
use App\Livewire\Panel\Questions\Index as QuestionIndex;
use App\Livewire\Panel\Settings\Categories;
use App\Livewire\Panel\Settings\CategoryForm;
use App\Livewire\Panel\Settings\OurCompany;
use App\Livewire\Panel\Settings\Recordings;
use App\Livewire\Panel\Settings\Tasks;
use App\Livewire\Panel\Settings\Webhook;
use App\Livewire\Panel\Tasks\Index as TaskIndex;
use App\Livewire\Panel\Tickets\Index as TicketIndex;
use App\Livewire\Panel\Tickets\Reports as TicketReports;
use App\Livewire\Panel\Tickets\Show as TicketShow;
use App\Models\ConversationCase;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->middleware(SetLocale::class)->name('home');

/*
| The panel, built on Livewire and Tailwind from the parts in
| resources/views/components/ui (docs/DESIGN.md).
*/
Route::prefix('panel')->name('panel.')->middleware([SetLocale::class, DevAutoLogin::class])->group(function (): void {
    Route::get('/login', Login::class)->name('login');

    Route::post('/logout', function (Request $request): RedirectResponse {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('panel.login');
    })->name('logout');

    // The language switch: remembers the choice in a cookie for a year.
    Route::post('/locale/{locale}', function (string $locale): RedirectResponse {
        abort_unless(SetLocale::isSupported($locale), 404);

        return back()->withCookie(cookie(SetLocale::COOKIE, $locale, 60 * 24 * 365));
    })->name('locale');

    Route::middleware(EnsurePanelAccess::class)->group(function (): void {
        Route::get('/', Dashboard::class)->name('dashboard');
        Route::get('/tickets', TicketIndex::class)->name('tickets.index');
        Route::get('/tickets/{ticket}', TicketShow::class)->whereUuid('ticket')->name('tickets.show');
        Route::get('/products', ProductIndex::class)->name('products.index');
        Route::get('/groups', GroupIndex::class)->name('groups.index');
        Route::get('/groups/{chat}/edit', GroupForm::class)->whereNumber('chat')->name('groups.edit');
        Route::get('/employees', EmployeeIndex::class)->name('employees.index');
        Route::get('/employees/{contact}', EmployeeForm::class)->whereNumber('contact')->name('employees.edit');
        Route::get('/roles', PositionIndex::class)->name('positions.index');
        Route::get('/roles/create', PositionForm::class)->name('positions.create');
        Route::get('/roles/{position}/edit', PositionForm::class)->whereNumber('position')->name('positions.edit');
        Route::get('/clients', ClientIndex::class)->name('clients.index');
        Route::get('/clients/create', ClientForm::class)->name('clients.create');
        Route::get('/clients/{company}/edit', ClientForm::class)->whereUuid('company')->name('clients.edit');
        Route::get('/contacts', ContactIndex::class)->name('contacts.index');
        Route::get('/chats', ChatIndex::class)->name('chats.index');
        Route::get('/chats/{chat}', ChatShow::class)->whereNumber('chat')->name('chats.show');

        // The bot's screens: admins and the CEO; each component checks the role itself.
        Route::get('/bots', BotIndex::class)->name('bots.index');
        Route::get('/bots/{bot}/edit', BotSettings::class)->whereUuid('bot')->name('bots.edit');
        Route::get('/bots/{bot}/teach', BotTeach::class)->whereUuid('bot')->name('bots.teach');
        Route::get('/bots/{bot}/test', BotTestChat::class)->whereUuid('bot')->name('bots.test');
        Route::get('/knowledge', KnowledgeIndex::class)->name('knowledge.index');
        Route::get('/knowledge/create', KnowledgeForm::class)->name('knowledge.create');
        Route::get('/knowledge/{document}/edit', KnowledgeForm::class)->whereNumber('document')->name('knowledge.edit');
        Route::get('/test-questions', QuestionIndex::class)->name('questions.index');
        Route::get('/test-questions/create', QuestionForm::class)->name('questions.create');
        Route::get('/test-questions/{record}/edit', QuestionForm::class)->whereNumber('record')->name('questions.edit');
        Route::get('/checks', CheckIndex::class)->name('checks.index');
        Route::get('/checks/{check}', CheckShow::class)->whereNumber('check')->name('checks.show');
        Route::get('/files', FileIndex::class)->name('files.index');

        Route::get('/tasks', TaskIndex::class)->name('tasks.index');
        Route::get('/ticket-reports', TicketReports::class)->name('ticket-reports.index');
        Route::get('/settings/company', OurCompany::class)->name('settings.company');
        Route::get('/settings/categories', Categories::class)->name('settings.categories');
        Route::get('/settings/categories/create', CategoryForm::class)->name('settings.categories.create');
        Route::get('/settings/categories/{category}/edit', CategoryForm::class)->whereNumber('category')->name('settings.categories.edit');
        Route::get('/settings/recordings', Recordings::class)->name('settings.recordings');
        Route::get('/settings/webhook', Webhook::class)->name('settings.webhook');
        Route::get('/settings/tasks', Tasks::class)->name('settings.tasks');
    });
});

// The panel used to live at /admin: old addresses keep working.
Route::redirect('/admin', '/panel');
Route::redirect('/admin/login', '/panel/login');
Route::redirect('/admin/tickets', '/panel/tickets');
Route::redirect('/admin/chats', '/panel/chats');
Route::redirect('/admin/clients', '/panel/clients');
Route::redirect('/admin/clients/create', '/panel/clients/create');
Route::redirect('/admin/contacts', '/panel/contacts');
Route::redirect('/admin/bots', '/panel/bots');
Route::redirect('/admin/knowledge-documents', '/panel/knowledge');
Route::redirect('/admin/knowledge-documents/create', '/panel/knowledge/create');
Route::redirect('/admin/test-questions', '/panel/test-questions');
Route::redirect('/admin/test-questions/create', '/panel/test-questions/create');
Route::redirect('/admin/checks', '/panel/checks');
Route::redirect('/admin/files', '/panel/files');
Route::redirect('/admin/settings/webhook', '/panel/settings/webhook');
Route::get('/admin/clients/{company}/edit', fn (string $company) => redirect()->route('panel.clients.edit', ['company' => $company]))->whereUuid('company');
Route::get('/admin/tickets/{ticket}', fn (int $ticket) => redirect()->route('panel.tickets.show', ['ticket' => ConversationCase::findOrFail($ticket)->uuid]))->whereNumber('ticket');
Route::get('/admin/bots/{bot}/{page}', fn (string $bot, string $page) => redirect()->route('panel.bots.'.$page, ['bot' => $bot]))->whereUuid('bot')->whereIn('page', ['edit', 'teach', 'test']);
Route::get('/admin/knowledge-documents/{document}/edit', fn (string $document) => redirect()->route('panel.knowledge.edit', ['document' => $document]))->whereNumber('document');
Route::get('/admin/test-questions/{record}/edit', fn (string $record) => redirect()->route('panel.questions.edit', ['record' => $record]))->whereNumber('record');
Route::get('/admin/checks/{check}', fn (string $check) => redirect()->route('panel.checks.show', ['check' => $check]))->whereNumber('check');
