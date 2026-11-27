<?php

declare(strict_types=1);

namespace App\Filament\Resources\KnowledgeDocuments\Tables;

use App\Enums\KnowledgeStatus;
use App\Filament\Resources\KnowledgeDocuments\KnowledgeDocumentResource;
use App\Models\KnowledgeDocument;
use App\Releases\ReleaseManager;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class KnowledgeDocumentsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('updated_at', 'desc')
            ->columns([
                TextColumn::make('title')->label(__('Title'))->searchable()->sortable()->wrap(),
                TextColumn::make('bot.name')->label(__('Bot'))->sortable(),
                TextColumn::make('state')
                    ->label(__('State'))
                    ->badge()
                    ->state(fn (KnowledgeDocument $record): string => self::state($record))
                    ->color(fn (string $state): string => match ($state) {
                        __('Live') => 'success',
                        __('Live, edited') => 'warning',
                        __('Draft') => 'gray',
                        default => 'danger',
                    }),
                TextColumn::make('updated_at')->label(__('Edited'))->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('bot_id')->label(__('Bot'))->options(fn (): array => KnowledgeDocumentResource::teachableBots()),
            ])
            ->recordActions([
                EditAction::make(),
                Action::make('archive')
                    ->label(__('Remove from search'))
                    ->color('danger')
                    ->requiresConfirmation()
                    ->modalDescription(__('The bot stops finding this document after the next "Make live". The text is kept.'))
                    ->visible(fn (KnowledgeDocument $record): bool => KnowledgeDocumentResource::canEdit($record)
                        && $record->status === KnowledgeStatus::Published
                        && ! $record->archive_requested)
                    ->action(fn (KnowledgeDocument $record) => $record->update(['archive_requested' => true])),
                Action::make('restore')
                    ->label(__('Keep in search'))
                    ->visible(fn (KnowledgeDocument $record): bool => KnowledgeDocumentResource::canEdit($record)
                        && ($record->archive_requested || $record->status === KnowledgeStatus::Archived))
                    ->action(fn (KnowledgeDocument $record) => $record->update([
                        'archive_requested' => false,
                        'status' => $record->status === KnowledgeStatus::Archived ? KnowledgeStatus::Draft : $record->status,
                    ])),
                // Only a draft that was never live; a published document is removed from search instead.
                DeleteAction::make()->visible(fn (KnowledgeDocument $record): bool => KnowledgeDocumentResource::canDelete($record)),
            ]);
    }

    private static function state(KnowledgeDocument $document): string
    {
        if ($document->status === KnowledgeStatus::Archived) {
            return __('Removed');
        }

        if ($document->archive_requested) {
            return __('Will be removed');
        }

        if ($document->status === KnowledgeStatus::Draft) {
            return __('Draft');
        }

        $edited = $document->publishedRevision?->checksum
            !== app(ReleaseManager::class)->checksum((string) $document->title, (string) $document->content);

        return $edited ? __('Live, edited') : __('Live');
    }
}
