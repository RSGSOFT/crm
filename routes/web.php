<?php

use App\Http\Middleware\DevAutoLogin;
use App\Http\Middleware\EnsurePanelAccess;
use App\Http\Middleware\SetLocale;
use App\Livewire\Panel\Chats\Index as ChatIndex;
use App\Livewire\Panel\Dashboard;
use App\Livewire\Panel\Login;
use App\Livewire\Panel\Settings\Tasks;
use App\Livewire\Panel\Settings\Webhook;
use App\Livewire\Panel\Tickets\Index as TicketIndex;
use App\Livewire\Panel\Tickets\Show as TicketShow;
use App\Models\ConversationCase;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->middleware(SetLocale::class)->name('home');

// The language switch of the admin panel: remembers the choice in a cookie for a year.
Route::post('/admin/locale/{locale}', function (string $locale): RedirectResponse {
    abort_unless(SetLocale::isSupported($locale), 404);

    return back()->withCookie(cookie(SetLocale::COOKIE, $locale, 60 * 24 * 365));
})->name('admin.locale');

/*
| The panel built on Livewire and Tailwind. It replaces the Filament panel at
| /admin screen by screen; until a screen is rebuilt, the menu links to the old one.
*/
Route::prefix('panel')->name('panel.')->middleware([SetLocale::class, DevAutoLogin::class])->group(function (): void {
    Route::get('/login', Login::class)->name('login');

    Route::post('/logout', function (Request $request): RedirectResponse {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('panel.login');
    })->name('logout');

    Route::middleware(EnsurePanelAccess::class)->group(function (): void {
        Route::get('/', Dashboard::class)->name('dashboard');
        Route::get('/tickets', TicketIndex::class)->name('tickets.index');
        Route::get('/tickets/{ticket}', TicketShow::class)->whereUuid('ticket')->name('tickets.show');
        Route::get('/chats', ChatIndex::class)->name('chats.index');
        Route::get('/settings/webhook', Webhook::class)->name('settings.webhook');
        Route::get('/settings/tasks', Tasks::class)->name('settings.tasks');
    });
});

// Screens already moved to the new panel: old addresses keep working.
Route::redirect('/admin/tickets', '/panel/tickets');
Route::redirect('/admin/chats', '/panel/chats');
Route::get('/admin/tickets/{ticket}', fn (int $ticket) => redirect()->route('panel.tickets.show', ['ticket' => ConversationCase::findOrFail($ticket)->uuid]))->whereNumber('ticket');
