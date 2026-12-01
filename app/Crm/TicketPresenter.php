<?php

declare(strict_types=1);

namespace App\Crm;

use App\Enums\CaseStatus;
use App\Enums\ContactKind;
use App\Models\Company;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\ConversationCase;
use App\Panel\WorkspaceScope;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;

/**
 * Words and option lists the ticket screens show.
 */
final class TicketPresenter
{
    /**
     * Time between two moments in words: "12 min", "3 h 5 min".
     */
    public static function span(?CarbonInterface $from, ?CarbonInterface $to): ?string
    {
        if ($from === null || $to === null) {
            return null;
        }

        $minutes = max(0, (int) round($from->diffInSeconds($to) / 60));

        return $minutes < 60
            ? __(':minutes min', ['minutes' => $minutes])
            : __(':hours h :minutes min', ['hours' => intdiv($minutes, 60), 'minutes' => $minutes % 60]);
    }

    /**
     * The same in working time: nights and days off between the two moments are not counted.
     */
    public static function workSpan(?CarbonInterface $from, ?CarbonInterface $to): ?string
    {
        if ($from === null || $to === null) {
            return null;
        }

        $minutes = WorkingHours::minutesBetween($from, $to);

        return $minutes < 60
            ? __(':minutes min', ['minutes' => $minutes])
            : __(':hours h :minutes min', ['hours' => intdiv($minutes, 60), 'minutes' => $minutes % 60]);
    }

    /**
     * Who sees the AI's own solution and report of a ticket: an admin always; everyone else only once
     * bots.reports.show_to_operators is switched on (owner, 2026-12-01: hidden for the first month).
     */
    public static function seesAiReport(?int $workspaceId): bool
    {
        return WorkspaceScope::canTeach($workspaceId)
            || ((bool) config('bots.reports.show_to_operators') && WorkspaceScope::canSee($workspaceId));
    }

    public static function closedHow(ConversationCase $ticket): string
    {
        return match ($ticket->closed_reason) {
            SolvedQuestion::CLOSED_BY_CLIENT => __('By the client: they pressed "Yes, solved"'),
            TicketTracker::CLOSED_BY_SILENCE => __('By itself, after a long silence'),
            TicketTracker::CLOSED_BY_THANKS => __('By the bot: the client wrote that it is solved'),
            default => $ticket->closedBy === null ? __('By hand') : __('By hand: :name', ['name' => $ticket->closedBy->name]),
        };
    }

    public static function verdict(ConversationCase $ticket): string
    {
        return match (true) {
            $ticket->client_verdict === SolvedQuestion::SOLVED => __('Solved'),
            $ticket->client_verdict === SolvedQuestion::NOT_SOLVED => __('Not solved'),
            $ticket->solved_asked_at === null => __('not asked yet'),
            default => __('asked, no answer'),
        };
    }

    public static function chatName(?Conversation $conversation): string
    {
        if ($conversation === null) {
            return '—';
        }

        return $conversation->title
            ?: ($conversation->contact?->displayName() ?? __('Chat :id', ['id' => $conversation->external_chat_id]));
    }

    /**
     * The badge colour of a ticket status, one of the colours of x-ui.badge.
     */
    public static function statusColor(CaseStatus $status): string
    {
        return match ($status) {
            CaseStatus::Open => 'warning',
            CaseStatus::Resolved => 'success',
            CaseStatus::Abandoned => 'danger',
        };
    }

    /**
     * @return array<string, string>
     */
    public static function statusOptions(): array
    {
        $options = [];

        foreach (CaseStatus::cases() as $status) {
            $options[$status->value] = $status->label();
        }

        return $options;
    }

    /**
     * The people a ticket may be given to: ours whose position takes tickets.
     *
     * @return array<int, string>
     */
    public static function assigneeOptions(int $workspaceId): array
    {
        return WorkspaceScope::apply(Contact::query())
            ->whereIn('kind', ContactKind::ours())
            ->where('workspace_id', $workspaceId)
            ->whereHas('position', fn (Builder $position) => $position->where('takes_tickets', true)->where('is_active', true))
            ->orderBy('first_name')
            ->get()
            ->mapWithKeys(fn (Contact $contact): array => [$contact->id => $contact->displayName()])
            ->all();
    }

    /**
     * Our employees the logged-in person may see: contact id => name.
     *
     * @return array<int, string>
     */
    public static function staffOptions(?int $workspaceId = null): array
    {
        return WorkspaceScope::apply(Contact::query())
            ->whereIn('kind', ContactKind::ours())
            ->when($workspaceId !== null, fn (Builder $query) => $query->where('workspace_id', $workspaceId))
            ->orderBy('first_name')
            ->get()
            ->mapWithKeys(fn (Contact $contact): array => [$contact->id => $contact->displayName()])
            ->all();
    }

    /**
     * Clients the logged-in person may see: company id => name.
     *
     * @return array<int, string>
     */
    public static function companyOptions(): array
    {
        return WorkspaceScope::apply(Company::query())->orderBy('name')->pluck('name', 'id')->all();
    }
}
