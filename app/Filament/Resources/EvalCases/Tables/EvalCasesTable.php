<?php

declare(strict_types=1);

namespace App\Filament\Resources\EvalCases\Tables;

use App\Filament\Resources\KnowledgeDocuments\KnowledgeDocumentResource;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class EvalCasesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('title')->label(__('Question'))->searchable()->sortable()->wrap(),
                TextColumn::make('question')->label(__('The customer writes'))->limit(80)->wrap()->searchable(),
                TextColumn::make('bot.name')->label(__('Bot'))->sortable(),
                IconColumn::make('is_critical')->label(__('Critical'))->boolean(),
                IconColumn::make('is_active')->label(__('In use'))->boolean(),
            ])
            ->filters([
                SelectFilter::make('bot_id')->label(__('Bot'))->options(fn (): array => KnowledgeDocumentResource::teachableBots()),
            ])
            ->recordActions([
                EditAction::make(),
            ]);
    }
}
