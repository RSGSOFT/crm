<?php

declare(strict_types=1);

namespace App\Filament\Resources\KnowledgeDocuments\Schemas;

use App\Filament\Resources\KnowledgeDocuments\KnowledgeDocumentResource;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class KnowledgeDocumentForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Select::make('bot_id')
                    ->label(__('Bot'))
                    ->options(fn (): array => KnowledgeDocumentResource::teachableBots())
                    ->required()
                    ->disabledOn('edit'),
                TextInput::make('title')
                    ->label(__('Title'))
                    ->required()
                    ->maxLength(255)
                    ->helperText(__('A short name of the topic, for example "Delivery" or "Warranty". The bot also searches by it.')),
                Textarea::make('content')
                    ->label(__('Text'))
                    ->required()
                    ->rows(20)
                    ->maxLength(200000)
                    ->helperText(__('Plain text. Separate topics with an empty line. Do not put prices or stock here if they change often. The bot uses this text only after "Make live" on the bot\'s Teach page.')),
            ]);
    }
}
