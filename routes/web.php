<?php

use App\Http\Middleware\SetLocale;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// The language switch of the admin panel: remembers the choice in a cookie for a year.
Route::post('/admin/locale/{locale}', function (string $locale): RedirectResponse {
    abort_unless(SetLocale::isSupported($locale), 404);

    return back()->withCookie(cookie(SetLocale::COOKIE, $locale, 60 * 24 * 365));
})->name('admin.locale');
