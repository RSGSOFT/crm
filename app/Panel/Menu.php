<?php

declare(strict_types=1);

namespace App\Panel;

use App\Enums\CaseStatus;
use App\Filament\Support\WorkspaceScope;
use App\Models\ConversationCase;
use App\Models\User;

/**
 * The side menu of the panel, by role: operators see the Service group only,
 * the CEO also sees the bot's screens, admins also see Settings.
 *
 * While the panel is being moved off Filament, an item whose screen is not
 * rebuilt yet points at the old address under /admin.
 */
final class Menu
{
    /**
     * @return list<array{label: string, items: list<array{label: string, url: string, icon: string, active: bool, badge: ?string}>}>
     */
    public static function for(User $user): array
    {
        $groups = [[
            'label' => __('Service'),
            'items' => [
                self::item(__('Tickets'), 'panel.tickets.index', 'inbox-stack', self::openTickets()),
                self::old(__('Clients'), 'clients', 'building-storefront'),
                self::old(__('Contacts'), 'contacts', 'users'),
            ],
        ]];

        if ($user->seesBotScreens()) {
            $groups[] = [
                'label' => __('AI bot'),
                'items' => [
                    self::old(__('Bots'), 'bots', 'chat-bubble-left-right'),
                    self::old(__('Knowledge'), 'knowledge-documents', 'book-open'),
                    self::old(__('Test questions'), 'test-questions', 'question-mark-circle'),
                    self::old(__('Checks'), 'checks', 'clipboard-document-check'),
                    self::item(__('Chats'), 'panel.chats.index', 'chat-bubble-left-ellipsis'),
                    self::old(__('Files'), 'files', 'paper-clip'),
                ],
            ];
        }

        if (WorkspaceScope::teachableWorkspaces() !== []) {
            $groups[] = [
                'label' => __('Settings'),
                'items' => [
                    self::item(__('Telegram webhook'), 'panel.settings.webhook', 'signal'),
                    self::item(__('Background tasks'), 'panel.settings.tasks', 'clock'),
                ],
            ];
        }

        return $groups;
    }

    /**
     * @return array{label: string, url: string, icon: string, active: bool, badge: ?string}
     */
    private static function item(string $label, string $route, string $icon, ?string $badge = null): array
    {
        return ['label' => $label, 'url' => route($route), 'icon' => $icon, 'active' => request()->routeIs($route) || request()->routeIs(preg_replace('/\.index$/', '.*', $route)), 'badge' => $badge];
    }

    /**
     * A screen that still lives in the old panel.
     *
     * @return array{label: string, url: string, icon: string, active: bool, badge: ?string}
     */
    private static function old(string $label, string $path, string $icon, ?string $badge = null): array
    {
        return ['label' => $label, 'url' => url('/admin/'.$path), 'icon' => $icon, 'active' => false, 'badge' => $badge];
    }

    private static function openTickets(): ?string
    {
        $open = WorkspaceScope::apply(ConversationCase::query())->where('status', CaseStatus::Open)->count();

        return $open === 0 ? null : (string) $open;
    }
}
