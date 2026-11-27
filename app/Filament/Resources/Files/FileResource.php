<?php

declare(strict_types=1);

namespace App\Filament\Resources\Files;

use App\Filament\Resources\Files\Pages\ListFiles;
use App\Filament\Support\WorkspaceScope;
use App\Models\File;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Files the bot can send to clients. They are added in Telegram, not here:
 * the server keeps only Telegram's id of each file.
 */
class FileResource extends Resource
{
    protected static ?string $model = File::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPaperClip;

    protected static ?string $slug = 'files';

    protected static ?int $navigationSort = 6;

    public static function getNavigationLabel(): string
    {
        return __('Files');
    }

    public static function getModelLabel(): string
    {
        return __('file');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Files');
    }

    public static function getNavigationGroup(): string
    {
        return __('AI bot');
    }

    public static function canViewAny(): bool
    {
        return WorkspaceScope::seesBotScreens();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('name')
            ->description(__('To add a file, our employee sends it to the bot in a private Telegram chat with the caption "/file Name". The file itself is not stored here, only its Telegram id.'))
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable()->sortable(),
                TextColumn::make('description')->label(__('When to send it'))->wrap()->placeholder('—'),
                TextColumn::make('bot.name')->label(__('Bot'))->placeholder('—'),
                TextColumn::make('updated_at')->label(__('Edited'))->since()->sortable(),
            ])
            ->recordActions([
                Action::make('rename')
                    ->label(__('Edit'))
                    ->icon(Heroicon::OutlinedPencilSquare)
                    ->visible(fn (File $record): bool => WorkspaceScope::canTeach($record->workspace_id))
                    ->fillForm(fn (File $record): array => ['name' => $record->name, 'description' => $record->description])
                    ->schema([
                        TextInput::make('name')->label(__('Name'))->required()->maxLength(255),
                        Textarea::make('description')
                            ->label(__('When to send it'))
                            ->rows(2)
                            ->maxLength(1000)
                            ->helperText(__('The bot reads this line to decide which file fits the question.')),
                    ])
                    ->action(function (File $record, array $data): void {
                        abort_unless(WorkspaceScope::canTeach($record->workspace_id), 403);

                        $record->update([
                            'name' => trim((string) $data['name']),
                            'description' => filled($data['description'] ?? null) ? trim((string) $data['description']) : null,
                        ]);

                        Notification::make()->title(__('Saved'))->success()->send();
                    }),
                Action::make('remove')
                    ->label(__('Remove'))
                    ->icon(Heroicon::OutlinedTrash)
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription(__('The bot will no longer be able to send this file. The file stays in Telegram.'))
                    ->visible(fn (File $record): bool => WorkspaceScope::canTeach($record->workspace_id))
                    ->action(function (File $record): void {
                        abort_unless(WorkspaceScope::canTeach($record->workspace_id), 403);

                        $record->delete();

                        Notification::make()->title(__('Removed'))->success()->send();
                    }),
            ]);
    }

    public static function getEloquentQuery(): Builder
    {
        return WorkspaceScope::apply(parent::getEloquentQuery())->with('bot');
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
            'index' => ListFiles::route('/'),
        ];
    }
}
