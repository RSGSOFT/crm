<?php

declare(strict_types=1);

namespace App\Filament\Resources\Bots\Tables;

use App\Filament\Resources\Bots\BotResource;
use App\Models\Bot;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class BotsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(__('Name'))->searchable()->sortable(),
                TextColumn::make('username')->label(__('Telegram'))->prefix('@')->searchable(),
                TextColumn::make('workspace.name')->label(__('Workspace'))->sortable(),
                TextColumn::make('model')->label(__('Model'))->placeholder(__('default')),
                TextColumn::make('currentRelease.number')->label(__('Live release'))->placeholder(__('none')),
                IconColumn::make('is_active')->label(__('Active'))->boolean(),
            ])
            ->recordActions([
                Action::make('teach')
                    ->label(__('Teach'))
                    ->icon(Heroicon::OutlinedAcademicCap)
                    ->url(fn (Bot $record): string => BotResource::getUrl('teach', ['record' => $record]))
                    ->visible(fn (Bot $record): bool => BotResource::canEdit($record)),
                Action::make('test')
                    ->label(__('Test chat'))
                    ->icon(Heroicon::OutlinedChatBubbleBottomCenterText)
                    ->url(fn (Bot $record): string => BotResource::getUrl('test', ['record' => $record]))
                    ->visible(fn (Bot $record): bool => BotResource::canEdit($record)),
                EditAction::make()->label(__('Settings')),
            ]);
    }
}
