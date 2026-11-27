<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Http\Middleware\DevAutoLogin;
use App\Http\Middleware\SetLocale;
use Filament\Actions\Action;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Navigation\NavigationGroup;
use Filament\Pages\Dashboard;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\Support\Enums\Width;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * The admin panel at /admin: where bots are configured and taught.
 * Who may log in is decided by User::canAccessPanel().
 */
class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('admin')
            ->path('admin')
            ->viteTheme('resources/css/filament/admin/theme.css')
            ->login()
            ->brandName('RSG Service CRM')
            ->maxContentWidth(Width::Full)
            ->colors([
                'primary' => Color::Sky,
            ])
            ->userMenuItems($this->languageItems())
            ->navigationGroups([
                NavigationGroup::make()->label(fn (): string => __('Service')),
                NavigationGroup::make()->label(fn (): string => __('AI bot')),
                NavigationGroup::make()->label(fn (): string => __('Settings')),
            ])
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->pages([
                Dashboard::class,
            ])
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                SetLocale::class,
                StartSession::class,
                // Must stay above AuthenticateSession: Laravel moves the login check right before that one.
                DevAutoLogin::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }

    /**
     * One menu entry per language of the panel.
     *
     * @return array<string, Action>
     */
    private function languageItems(): array
    {
        $items = [];

        foreach ((array) config('bots.admin.locales') as $locale => $name) {
            $items['locale_'.$locale] = Action::make('locale_'.$locale)
                ->label((string) $name)
                ->icon(fn (): string => app()->getLocale() === $locale ? 'heroicon-o-check' : 'heroicon-o-language')
                ->url(fn (): string => route('admin.locale', ['locale' => $locale]))
                ->postToUrl();
        }

        return $items;
    }
}
