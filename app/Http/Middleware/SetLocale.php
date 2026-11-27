<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Shows the admin panel in the language the person picked (kept in a cookie).
 * Without a choice the panel uses APP_LOCALE.
 */
class SetLocale
{
    public const COOKIE = 'locale';

    public function handle(Request $request, Closure $next): Response
    {
        $locale = $request->cookie(self::COOKIE);

        if (is_string($locale) && self::isSupported($locale)) {
            app()->setLocale($locale);
        }

        return $next($request);
    }

    public static function isSupported(string $locale): bool
    {
        return array_key_exists($locale, (array) config('bots.admin.locales'));
    }
}
