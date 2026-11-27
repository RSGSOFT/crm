<?php

declare(strict_types=1);

namespace App\Filament\Resources\Tickets;

use App\Crm\SolvedQuestion;
use App\Crm\TicketTracker;
use App\Enums\CaseStatus;
use App\Enums\ContactKind;
use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Resources\Conversations\ConversationResource;
use App\Filament\Resources\Tickets\Pages\ListTickets;
use App\Filament\Resources\Tickets\Pages\ViewTicket;
use App\Filament\Support\WorkspaceScope;
use App\Models\Contact;
use App\Models\ConversationCase;
use BackedEnum;
use Carbon\CarbonInterface;
use Filament\Actions\Action;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\Select;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Tickets: one issue of a client inside a chat. They open by themselves when a
 * client writes; here people see the queue, take a ticket and close it.
 */
class TicketResource extends Resource
{
    protected static ?string $model = ConversationCase::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedInboxStack;

    protected static ?string $slug = 'tickets';

    protected static ?int $navigationSort = 1;

    public static function getNavigationLabel(): string
    {
        return __('Tickets');
    }

    public static function getModelLabel(): string
    {
        return __('ticket');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Tickets');
    }

    public static function getNavigationGroup(): string
    {
        return __('Service');
    }

    public static function getNavigationBadge(): ?string
    {
        $open = self::getEloquentQuery()->where('status', CaseStatus::Open)->count();

        return $open === 0 ? null : (string) $open;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('last_message_at', 'desc')
            ->columns([
                TextColumn::make('id')->label(__('Ticket'))->prefix('#')->sortable(),
                TextColumn::make('topic')
                    ->label(__('Topic'))
                    ->wrap()
                    ->searchable()
                    ->placeholder('—')
                    ->description(fn (ConversationCase $record): string => $record->conversation === null ? '' : ConversationResource::name($record->conversation)),
                TextColumn::make('company.name')->label(__('Client'))->placeholder(__('not linked'))->sortable(),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (CaseStatus $state): string => $state->label())
                    ->color(fn (CaseStatus $state): string => $state->color()),
                TextColumn::make('assignee')
                    ->label(__('Employee'))
                    ->state(fn (ConversationCase $record): ?string => $record->assignee?->displayName())
                    ->placeholder(__('nobody yet')),
                TextColumn::make('first_reply')
                    ->label(__('First answer after'))
                    ->state(fn (ConversationCase $record): ?string => self::span($record->started_at, $record->first_reply_at))
                    ->placeholder(__('no answer yet')),
                TextColumn::make('started_at')->label(__('Opened'))->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label(__('Status'))
                    ->options(self::statusOptions())
                    ->default(CaseStatus::Open->value),
                SelectFilter::make('company_id')->label(__('Client'))->options(fn (): array => CompanyResource::options()),
                SelectFilter::make('assigned_contact_id')->label(__('Employee'))->options(fn (): array => self::staffOptions()),
            ])
            ->recordActions([
                ViewAction::make(),
                self::assignAction(),
                self::closeAction(),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make(__('Ticket'))
                    ->columns(3)
                    ->schema([
                        TextEntry::make('status')
                            ->label(__('Status'))
                            ->badge()
                            ->formatStateUsing(fn (CaseStatus $state): string => $state->label())
                            ->color(fn (CaseStatus $state): string => $state->color()),
                        TextEntry::make('company.name')->label(__('Client'))->placeholder(__('not linked')),
                        TextEntry::make('location.name')->label(__('Location'))->placeholder('—'),
                        TextEntry::make('chat')
                            ->label(__('Chat'))
                            ->state(fn (ConversationCase $record): string => $record->conversation === null ? '' : ConversationResource::name($record->conversation)),
                        TextEntry::make('opened_by')
                            ->label(__('Opened by'))
                            ->state(fn (ConversationCase $record): ?string => $record->openedBy?->displayName())
                            ->placeholder('—'),
                        TextEntry::make('assignee')
                            ->label(__('Employee'))
                            ->state(fn (ConversationCase $record): ?string => $record->assignee?->displayName())
                            ->placeholder(__('nobody yet')),
                        TextEntry::make('started_at')->label(__('Opened'))->dateTime('Y-m-d H:i', (string) config('bots.timezone')),
                        TextEntry::make('first_reply')
                            ->label(__('First answer after'))
                            ->state(fn (ConversationCase $record): ?string => self::span($record->started_at, $record->first_reply_at))
                            ->placeholder(__('no answer yet')),
                        TextEntry::make('first_staff_reply')
                            ->label(__('First answer by an employee after'))
                            ->state(fn (ConversationCase $record): ?string => self::span($record->started_at, $record->first_staff_reply_at))
                            ->placeholder(__('no answer yet')),
                        TextEntry::make('client_verdict')
                            ->label(__('Client\'s verdict'))
                            ->formatStateUsing(fn (string $state): string => $state === SolvedQuestion::SOLVED ? __('Solved') : __('Not solved'))
                            ->placeholder(fn (ConversationCase $record): string => $record->solved_asked_at === null ? __('not asked yet') : __('asked, no answer')),
                        TextEntry::make('ended_at')
                            ->label(__('Closed'))
                            ->dateTime('Y-m-d H:i', (string) config('bots.timezone'))
                            ->visible(fn (ConversationCase $record): bool => ! $record->isOpen()),
                        TextEntry::make('closed_how')
                            ->label(__('How it was closed'))
                            ->state(fn (ConversationCase $record): string => self::closedHow($record))
                            ->visible(fn (ConversationCase $record): bool => ! $record->isOpen()),
                    ]),
                Section::make(__('Messages'))
                    ->schema([
                        ViewEntry::make('feed')->hiddenLabel()->view('filament.tickets.feed'),
                    ]),
            ]);
    }

    public static function assignAction(): Action
    {
        return Action::make('assign')
            ->label(__('Assign'))
            ->icon(Heroicon::OutlinedUser)
            ->color('gray')
            ->visible(fn (ConversationCase $record): bool => $record->isOpen() && WorkspaceScope::canWorkTickets($record->workspace_id))
            ->fillForm(fn (ConversationCase $record): array => ['assigned_contact_id' => $record->assigned_contact_id])
            ->schema([
                Select::make('assigned_contact_id')
                    ->label(__('Employee'))
                    ->options(fn (ConversationCase $record): array => self::staffOptions($record->workspace_id))
                    ->helperText(__('Only people marked as our employees on the Contacts page are listed.')),
            ])
            ->action(function (ConversationCase $record, array $data): void {
                abort_unless(WorkspaceScope::canWorkTickets($record->workspace_id), 403);

                $contactId = filled($data['assigned_contact_id'] ?? null) ? (int) $data['assigned_contact_id'] : null;

                abort_unless($contactId === null || array_key_exists($contactId, self::staffOptions($record->workspace_id)), 403);

                $record->update(['assigned_contact_id' => $contactId]);

                Notification::make()->title(__('Saved'))->success()->send();
            });
    }

    public static function closeAction(): Action
    {
        return Action::make('close')
            ->label(__('Close'))
            ->icon(Heroicon::OutlinedCheckCircle)
            ->color('success')
            ->requiresConfirmation()
            ->modalHeading(__('Close the ticket?'))
            ->modalDescription(__('The ticket is marked as solved. If the client writes again, a new ticket opens.'))
            ->visible(fn (ConversationCase $record): bool => $record->isOpen() && WorkspaceScope::canWorkTickets($record->workspace_id))
            ->action(function (ConversationCase $record): void {
                abort_unless(WorkspaceScope::canWorkTickets($record->workspace_id), 403);

                app(TicketTracker::class)->close($record, WorkspaceScope::user());

                Notification::make()->title(__('The ticket is closed.'))->success()->send();
            });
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
     * Our employees the logged-in person may see: contact id => name.
     *
     * @return array<int, string>
     */
    public static function staffOptions(?int $workspaceId = null): array
    {
        return WorkspaceScope::apply(Contact::query())
            ->where('kind', ContactKind::Staff)
            ->when($workspaceId !== null, fn (Builder $query) => $query->where('workspace_id', $workspaceId))
            ->orderBy('first_name')
            ->get()
            ->mapWithKeys(fn (Contact $contact): array => [$contact->id => $contact->displayName()])
            ->all();
    }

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

    public static function closedHow(ConversationCase $ticket): string
    {
        if ($ticket->closed_reason === SolvedQuestion::CLOSED_BY_CLIENT) {
            return __('By the client: they pressed "Yes, solved"');
        }

        if ($ticket->closed_reason === TicketTracker::CLOSED_BY_SILENCE) {
            return __('By itself, after a long silence');
        }

        return $ticket->closedBy === null ? __('By hand') : __('By hand: :name', ['name' => $ticket->closedBy->name]);
    }

    public static function getEloquentQuery(): Builder
    {
        return WorkspaceScope::apply(parent::getEloquentQuery())->with(['conversation.contact', 'company', 'assignee']);
    }

    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTickets::route('/'),
            'view' => ViewTicket::route('/{record}'),
        ];
    }
}
