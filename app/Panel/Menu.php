<?php

declare(strict_types=1);

namespace App\Panel;

use App\Enums\CaseStatus;
use App\Livewire\Panel\Tickets\Reports as TicketReports;
use App\Models\ConversationCase;
use App\Models\Task;
use App\Models\User;

/**
 * The side menu of the panel, by role: operators see the Service group only, the head of service
 * also our groups and employees, the CEO also the bot's screens, admins also Settings.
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
                self::item(__('Conversations'), 'panel.chats.index', 'chat-bubble-left-right'),
                self::item(__('Tickets'), 'panel.tickets.index', 'inbox-stack', self::openTickets()),
                self::item(__('Clients'), 'panel.clients.index', 'building-storefront'),
                self::item(__('Contacts'), 'panel.contacts.index', 'users'),
                self::item(__('Products'), 'panel.products.index', 'cube'),
            ],
        ]];

        // The AI's reports of tickets: admins only for the first month (bots.reports.show_to_operators).
        if (TicketReports::workspaces() !== []) {
            $groups[0]['items'][] = self::item(__('AI ticket reports'), 'panel.ticket-reports.index', 'sparkles');
        }

        if ($user->seesStaffScreens()) {
            // Our own groups and our employees, and what the AI is told about them: not daily work of an operator.
            $groups[0]['items'][] = self::item(__('Tasks'), 'panel.tasks.index', 'clipboard-document-list', self::openTasks());
            $groups[0]['items'][] = self::item(__('RSG groups'), 'panel.groups.index', 'user-group');
            $groups[0]['items'][] = self::item(__('Employees'), 'panel.employees.index', 'identification');
            $groups[0]['items'][] = self::item(__('Roles'), 'panel.positions.index', 'briefcase');
        }

        if ($user->seesBotScreens()) {
            $groups[] = [
                'label' => __('AI bot'),
                'items' => [
                    self::item(__('Bots'), 'panel.bots.index', 'cpu-chip'),
                    self::item(__('Knowledge'), 'panel.knowledge.index', 'book-open'),
                    self::item(__('Test questions'), 'panel.questions.index', 'question-mark-circle'),
                    self::item(__('Checks'), 'panel.checks.index', 'clipboard-document-check'),
                    self::item(__('Files'), 'panel.files.index', 'paper-clip'),
                ],
            ];
        }

        if (WorkspaceScope::teachableWorkspaces() !== []) {
            $groups[] = [
                'label' => __('Settings'),
                'items' => [
                    self::item(__('Our company'), 'panel.settings.company', 'building-office-2'),
                    self::item(__('Request categories'), 'panel.settings.categories', 'tag'),
                    self::item(__('Voice and video'), 'panel.settings.recordings', 'microphone'),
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

    private static function openTasks(): ?string
    {
        $open = WorkspaceScope::apply(Task::query())->where('status', Task::OPEN)->count();

        return $open === 0 ? null : (string) $open;
    }

    private static function openTickets(): ?string
    {
        $open = WorkspaceScope::apply(ConversationCase::query())->where('status', CaseStatus::Open)->count();

        return $open === 0 ? null : (string) $open;
    }
}
