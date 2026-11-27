<?php

declare(strict_types=1);

namespace App\Filament\Resources\EvalCases;

use App\Filament\Resources\EvalCases\Pages\CreateEvalCase;
use App\Filament\Resources\EvalCases\Pages\EditEvalCase;
use App\Filament\Resources\EvalCases\Pages\ListEvalCases;
use App\Filament\Resources\EvalCases\Schemas\EvalCaseForm;
use App\Filament\Resources\EvalCases\Tables\EvalCasesTable;
use App\Filament\Resources\KnowledgeDocuments\KnowledgeDocumentResource;
use App\Filament\Support\WorkspaceScope;
use App\Models\EvalCase;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The test questions of the bots: what a customer writes and what a good
 * answer must contain. A check runs them on the live bot and on the draft.
 *
 * A question is never deleted, only switched off, so earlier checks stay readable.
 */
class EvalCaseResource extends Resource
{
    protected static ?string $model = EvalCase::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static ?string $recordTitleAttribute = 'title';

    public static function getNavigationLabel(): string
    {
        return __('Test questions');
    }

    public static function getModelLabel(): string
    {
        return __('test question');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Test questions');
    }

    protected static ?string $slug = 'test-questions';

    protected static ?int $navigationSort = 3;

    public static function getNavigationGroup(): string
    {
        return __('AI bot');
    }

    /**
     * Operators work tickets only: the bot's screens are for admins and the CEO.
     */
    public static function canViewAny(): bool
    {
        return WorkspaceScope::seesBotScreens();
    }

    public static function form(Schema $schema): Schema
    {
        return EvalCaseForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return EvalCasesTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        return WorkspaceScope::apply(parent::getEloquentQuery());
    }

    public static function canCreate(): bool
    {
        return KnowledgeDocumentResource::teachableBots() !== [];
    }

    public static function canEdit(Model $record): bool
    {
        return WorkspaceScope::canTeach($record->workspace_id);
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
            'index' => ListEvalCases::route('/'),
            'create' => CreateEvalCase::route('/create'),
            'edit' => EditEvalCase::route('/{record}/edit'),
        ];
    }
}
