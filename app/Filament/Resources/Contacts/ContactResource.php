<?php

declare(strict_types=1);

namespace App\Filament\Resources\Contacts;

use App\Enums\ContactKind;
use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Resources\Contacts\Pages\ListContacts;
use App\Filament\Support\WorkspaceScope;
use App\Models\Contact;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Everyone who has written to the bot or in its groups. Here a person is marked
 * as our employee or as a client's employee, and linked to a company.
 */
class ContactResource extends Resource
{
    protected static ?string $model = Contact::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?string $slug = 'contacts';

    protected static ?int $navigationSort = 3;

    public static function getNavigationLabel(): string
    {
        return __('Contacts');
    }

    public static function getModelLabel(): string
    {
        return __('contact');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Contacts');
    }

    public static function getNavigationGroup(): string
    {
        return __('Service');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->label(__('Name'))
                    ->state(fn (Contact $record): string => $record->displayName())
                    ->searchable(['first_name', 'last_name', 'username']),
                TextColumn::make('username')->label(__('Telegram'))->prefix('@')->placeholder('—'),
                TextColumn::make('external_id')->label(__('Telegram id'))->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('kind')
                    ->label(__('Who this is'))
                    ->badge()
                    ->formatStateUsing(fn (ContactKind $state): string => $state->label())
                    ->color(fn (ContactKind $state): string => match ($state) {
                        ContactKind::Staff => 'success',
                        ContactKind::Client => 'info',
                        ContactKind::Unknown => 'gray',
                    }),
                TextColumn::make('company.name')->label(__('Client'))->placeholder('—'),
                TextColumn::make('updated_at')->label(__('Last seen'))->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('kind')->label(__('Who this is'))->options(self::kindOptions()),
                SelectFilter::make('company_id')->label(__('Client'))->options(fn (): array => CompanyResource::options()),
            ])
            ->recordActions([
                Action::make('role')
                    ->label(__('Set who this is'))
                    ->icon(Heroicon::OutlinedIdentification)
                    ->visible(fn (Contact $record): bool => WorkspaceScope::canTeach($record->workspace_id))
                    ->fillForm(fn (Contact $record): array => ['kind' => $record->kind->value, 'company_id' => $record->company_id])
                    ->schema([
                        Select::make('kind')
                            ->label(__('Who this is'))
                            ->options(self::kindOptions())
                            ->required()
                            ->selectablePlaceholder(false)
                            ->live()
                            ->helperText(__('Messages of our employees count as answers in a ticket. Messages of everyone else open tickets.')),
                        Select::make('company_id')
                            ->label(__('Client'))
                            ->options(fn (Contact $record): array => CompanyResource::options($record->workspace_id))
                            ->searchable()
                            ->visible(fn (Get $get): bool => $get('kind') !== ContactKind::Staff->value)
                            ->helperText(__('One person belongs to one company.')),
                    ])
                    ->action(function (Contact $record, array $data): void {
                        abort_unless(WorkspaceScope::canTeach($record->workspace_id), 403);

                        $kind = ContactKind::from((string) $data['kind']);
                        $companyId = $kind === ContactKind::Staff || blank($data['company_id'] ?? null) ? null : (int) $data['company_id'];

                        abort_unless($companyId === null || array_key_exists($companyId, CompanyResource::options($record->workspace_id)), 403);

                        $record->update(['kind' => $kind, 'company_id' => $companyId]);

                        Notification::make()->title(__('Saved'))->success()->send();
                    }),
            ]);
    }

    /**
     * @return array<string, string>
     */
    public static function kindOptions(): array
    {
        $options = [];

        foreach (ContactKind::cases() as $kind) {
            $options[$kind->value] = $kind->label();
        }

        return $options;
    }

    public static function getEloquentQuery(): Builder
    {
        return WorkspaceScope::apply(parent::getEloquentQuery())->with('company');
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
            'index' => ListContacts::route('/'),
        ];
    }
}
