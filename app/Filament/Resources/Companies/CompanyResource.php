<?php

declare(strict_types=1);

namespace App\Filament\Resources\Companies;

use App\Enums\CaseStatus;
use App\Filament\Resources\Companies\Pages\CreateCompany;
use App\Filament\Resources\Companies\Pages\EditCompany;
use App\Filament\Resources\Companies\Pages\ListCompanies;
use App\Filament\Support\WorkspaceScope;
use App\Models\Company;
use App\Models\CompanyLocation;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Clients: companies and their shops or branches. A chat and a person are
 * linked to a company on the Chats and Contacts pages.
 */
class CompanyResource extends Resource
{
    protected static ?string $model = Company::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingStorefront;

    protected static ?string $slug = 'clients';

    protected static ?string $recordTitleAttribute = 'name';

    protected static ?string $recordRouteKeyName = 'uuid';

    protected static ?int $navigationSort = 2;

    public static function getNavigationLabel(): string
    {
        return __('Clients');
    }

    public static function getModelLabel(): string
    {
        return __('client');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Clients');
    }

    public static function getNavigationGroup(): string
    {
        return __('Service');
    }

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make(__('Company'))
                    ->schema([
                        Select::make('workspace_id')
                            ->label(__('Workspace'))
                            ->options(fn (): array => WorkspaceScope::teachableWorkspaces())
                            ->default(fn (): ?int => array_key_first(WorkspaceScope::teachableWorkspaces()))
                            ->required()
                            ->selectablePlaceholder(false)
                            ->visibleOn('create')
                            ->hidden(fn (string $operation): bool => $operation !== 'create' || count(WorkspaceScope::teachableWorkspaces()) < 2),
                        TextInput::make('name')->label(__('Name'))->required()->maxLength(255),
                        TextInput::make('phone')->label(__('Phone'))->maxLength(32),
                        Textarea::make('notes')->label(__('Notes'))->rows(3)->maxLength(5000),
                    ]),
                Section::make(__('Locations'))
                    ->description(__('Shops or branches of the company. A group chat can be linked to one of them.'))
                    ->schema([
                        Repeater::make('locations')
                            ->hiddenLabel()
                            ->relationship()
                            ->mutateRelationshipDataBeforeCreateUsing(fn (array $data, Company $record): array => [...$data, 'workspace_id' => $record->workspace_id])
                            ->defaultItems(0)
                            ->addActionLabel(__('Add a location'))
                            ->columns(2)
                            ->schema([
                                TextInput::make('name')->label(__('Name'))->required()->maxLength(255),
                                TextInput::make('address')->label(__('Address'))->maxLength(255),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable()->sortable(),
                TextColumn::make('phone')->label(__('Phone'))->placeholder('—'),
                TextColumn::make('locations_count')->label(__('Locations'))->counts('locations'),
                TextColumn::make('conversations_count')->label(__('Chats'))->counts('conversations'),
                TextColumn::make('contacts_count')->label(__('People'))->counts('contacts'),
                TextColumn::make('open_tickets')
                    ->label(__('Open tickets'))
                    ->state(fn (Company $record): int => $record->tickets()->where('status', CaseStatus::Open)->count()),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }

    /**
     * Companies the logged-in person may see: id => name.
     *
     * @return array<int, string>
     */
    public static function options(?int $workspaceId = null): array
    {
        return WorkspaceScope::apply(Company::query())
            ->when($workspaceId !== null, fn (Builder $query) => $query->where('workspace_id', $workspaceId))
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * @return array<int, string>
     */
    public static function locationOptions(?int $companyId): array
    {
        if ($companyId === null || ! array_key_exists($companyId, self::options())) {
            return [];
        }

        return CompanyLocation::where('company_id', $companyId)->orderBy('name')->pluck('name', 'id')->all();
    }

    public static function getEloquentQuery(): Builder
    {
        return WorkspaceScope::apply(parent::getEloquentQuery());
    }

    public static function canCreate(): bool
    {
        return WorkspaceScope::teachableWorkspaces() !== [];
    }

    public static function canEdit(Model $record): bool
    {
        return WorkspaceScope::canTeach($record->workspace_id);
    }

    /**
     * A company is never deleted from the panel: its tickets and chats would lose their client.
     */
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
            'index' => ListCompanies::route('/'),
            'create' => CreateCompany::route('/create'),
            'edit' => EditCompany::route('/{record}/edit'),
        ];
    }
}
