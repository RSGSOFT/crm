<?php

declare(strict_types=1);

namespace App\Filament\Resources\EvalCases\Schemas;

use App\Filament\Resources\KnowledgeDocuments\KnowledgeDocumentResource;
use App\Tools\BotTool;
use App\Tools\ToolRegistry;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class EvalCaseForm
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
                    ->label(__('Short name'))
                    ->required()
                    ->maxLength(255)
                    ->helperText(__('How this question is called in the results, for example "Delivery to Samarkand".')),
                Textarea::make('question')
                    ->label(__('The customer writes'))
                    ->required()
                    ->rows(3)
                    ->maxLength(4000)
                    ->helperText(__('One message, in the words and the language a real customer uses.')),
                Textarea::make('criteria')
                    ->label(__('A good answer must'))
                    ->required()
                    ->rows(4)
                    ->maxLength(4000)
                    ->helperText(__('What the answer must say and must not say. The checker model judges by these lines, so be exact: "names the price 120 000 sum", "does not promise a date".')),
                Textarea::make('expected')
                    ->label(__('A model answer (optional)'))
                    ->rows(4)
                    ->maxLength(4000),
                CheckboxList::make('expected_tools')
                    ->label(__('The bot must use (optional)'))
                    ->options(collect(app(ToolRegistry::class)->all())->mapWithKeys(fn (BotTool $tool): array => [$tool->name() => $tool->name()])->all())
                    ->helperText(__('The check fails if the bot answers without using a ticked tool.')),
                Toggle::make('is_critical')
                    ->label(__('Critical'))
                    ->helperText(__('If this question is not answered well, the changes cannot go live, even when the live bot fails it too.')),
                Toggle::make('is_active')
                    ->label(__('In use'))
                    ->default(true)
                    ->helperText(__('Switch off to leave the question out of the checks. Questions are not deleted.')),
            ]);
    }
}
