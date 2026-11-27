<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * On a developer machine only: opens the admin panel without the login form.
 *
 * Works when both hold: APP_ENV is "local" and ADMIN_AUTO_LOGIN names an existing
 * person. Anywhere else it does nothing, whatever the setting says.
 */
class DevAutoLogin
{
    public function handle(Request $request, Closure $next): Response
    {
        $email = config('bots.admin.auto_login');

        if (app()->environment('local') && is_string($email) && $email !== '' && Auth::guest()) {
            $user = User::where('email', mb_strtolower($email))->first();

            if ($user !== null) {
                Auth::login($user);
            }
        }

        return $next($request);
    }
}
