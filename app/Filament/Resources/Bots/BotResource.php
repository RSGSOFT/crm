<?php

declare(strict_types=1);

namespace App\Filament\Resources\Bots;

use App\Filament\Resources\Bots\Pages\EditBot;
use App\Filament\Resources\Bots\Pages\ListBots;
use App\Filament\Resources\Bots\Pages\TeachBot;
use App\Filament\Resources\Bots\Pages\TestBot;
use App\Filament\Resources\Bots\Schemas\BotForm;
use App\Filament\Resources\Bots\Tables\BotsTable;
use App\Filament\Support\WorkspaceScope;
use App\Models\Bot;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Bots are created from the console (`bots:create`), because that step checks
 * the Telegram token. Here they are configured and taught.
 */
class BotResource extends Resource
{
    protected static ?string $model = Bot::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static ?string $recordTitleAttribute = 'name';

    // Page addresses carry the bot's uuid, not its number.
    protected static ?string $recordRouteKeyName = 'uuid';

    protected static ?int $navigationSort = 1;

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

    public static function getNavigationLabel(): string
    {
        return __('Bots');
    }

    public static function getModelLabel(): string
    {
        return __('bot');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Bots');
    }

    public static function form(Schema $schema): Schema
    {
        return BotForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return BotsTable::configure($table);
    }

    public static function getEloquentQuery(): Builder
    {
        return WorkspaceScope::apply(parent::getEloquentQuery());
    }

    public static function canCreate(): bool
    {
        return false;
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
            'index' => ListBots::route('/'),
            'edit' => EditBot::route('/{record}/edit'),
            'teach' => TeachBot::route('/{record}/teach'),
            'test' => TestBot::route('/{record}/test'),
        ];
    }
}
