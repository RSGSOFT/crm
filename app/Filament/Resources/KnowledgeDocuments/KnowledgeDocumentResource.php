<?php

declare(strict_types=1);

namespace App\Filament\Resources\KnowledgeDocuments;

use App\Enums\KnowledgeStatus;
use App\Filament\Resources\KnowledgeDocuments\Pages\CreateKnowledgeDocument;
use App\Filament\Resources\KnowledgeDocuments\Pages\EditKnowledgeDocument;
use App\Filament\Resources\KnowledgeDocuments\Pages\ListKnowledgeDocuments;
use App\Filament\Resources\KnowledgeDocuments\Schemas\KnowledgeDocumentForm;
use App\Filament\Resources\KnowledgeDocuments\Tables\KnowledgeDocumentsTable;
use App\Filament\Support\WorkspaceScope;
use App\Models\Bot;
use App\Models\KnowledgeDocument;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The knowledge documents of the bots. Editing changes the draft text only;
 * the bot searches the new text after the bot's next release ("Make live").
 *
 * Documents shared by a whole workspace are outside releases and are managed
 * from the console, so they are not listed here.
 */
class KnowledgeDocumentResource extends Resource
{
    protected static ?string $model = KnowledgeDocument::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    protected static ?string $recordTitleAttribute = 'title';

    public static function getNavigationLabel(): string
    {
        return __('Knowledge');
    }

    public static function getModelLabel(): string
    {
        return __('knowledge document');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Knowledge');
    }

    protected static ?int $navigationSort = 2;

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
        return KnowledgeDocumentForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return KnowledgeDocumentsTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        return WorkspaceScope::apply(parent::getEloquentQuery())->whereNotNull('bot_id');
    }

    public static function canCreate(): bool
    {
        return self::teachableBots() !== [];
    }

    public static function canEdit(Model $record): bool
    {
        return WorkspaceScope::canTeach($record->workspace_id);
    }

    /**
     * Only a document that was never live can be deleted; a published one is taken out of search instead.
     */
    public static function canDelete(Model $record): bool
    {
        return self::canEdit($record)
            && $record->status === KnowledgeStatus::Draft
            && ! $record->revisions()->exists();
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    /**
     * Bots the logged-in person may teach: id => name.
     *
     * @return array<int, string>
     */
    public static function teachableBots(): array
    {
        return WorkspaceScope::apply(Bot::query())
            ->orderBy('name')
            ->get(['id', 'name', 'workspace_id'])
            ->filter(fn (Bot $bot): bool => WorkspaceScope::canTeach($bot->workspace_id))
            ->mapWithKeys(fn (Bot $bot): array => [$bot->id => $bot->name])
            ->all();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListKnowledgeDocuments::route('/'),
            'create' => CreateKnowledgeDocument::route('/create'),
            'edit' => EditKnowledgeDocument::route('/{record}/edit'),
        ];
    }
}
