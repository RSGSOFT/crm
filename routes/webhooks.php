<?php

use App\Http\Controllers\TelegramWebhookController;
use Illuminate\Support\Facades\Route;

/*
| Channel webhooks. Loaded without the "web" middleware group: no session,
| no cookies, no CSRF. Each request is authenticated by the channel's secret.
*/

Route::post('/tg/{bot:uuid}', TelegramWebhookController::class)
    ->whereUuid('bot')
    ->name('telegram.webhook');
