<?php

declare(strict_types=1);

namespace App\Filament\Resources\Bots\Schemas;

use App\Enums\GroupReplyMode;
use App\Tools\BotTool;
use App\Tools\ToolRegistry;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Settings of one bot. The Telegram token and the webhook secret are never shown or edited here.
 */
class BotForm
{
    public static function configure(Schema $schema): Schema
    {
        $tools = app(ToolRegistry::class)->all();

        return $schema
            ->columns(1)
            ->components([
                Section::make(__('Bot'))
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')->label(__('Name'))->required()->maxLength(255),
                        Toggle::make('is_active')
                            ->label(__('Answers messages'))
                            ->helperText(__('When off, the bot ignores everything it receives.'))
                            ->inline(false),
                        TextInput::make('model')
                            ->label(__('Claude model'))
                            ->placeholder((string) config('bots.llm.claude.default_model'))
                            ->helperText(__('Leave empty to use the platform default.'))
                            ->maxLength(64),
                        TextInput::make('max_history')
                            ->label(__('Messages the bot remembers'))
                            ->numeric()
                            ->minValue(2)
                            ->maxValue(100)
                            ->placeholder((string) config('bots.memory.max_history')),
                    ]),

                Section::make(__('Group chats'))
                    ->schema([
                        Select::make('group_reply_mode')
                            ->label(__('In a group, answer'))
                            ->options([
                                GroupReplyMode::MentionOrReply->value => __('Only when mentioned or replied to'),
                                GroupReplyMode::Always->value => __('Every message'),
                            ])
                            ->placeholder(__('Platform default'))
                            ->helperText(__('"Every message" also needs privacy mode switched off for the bot in @BotFather.')),
                    ]),

                Section::make(__('Voice messages'))
                    ->schema([
                        Select::make('listen_voice')
                            ->label(__('Voice messages'))
                            ->options(['1' => __('Listen: turn them into text'), '0' => __('Do not listen')])
                            ->placeholder(__('Platform default'))
                            ->helperText(__('Each recording is sent to NeuronAI and costs 1 so\'m per second. One chat can be set differently on the Chats page.')),
                    ]),

                Section::make(__('What the bot can do'))
                    ->schema([
                        CheckboxList::make('enabled_tools')
                            ->label(__('Tools'))
                            ->options(collect($tools)->mapWithKeys(fn (BotTool $tool): array => [$tool->name() => $tool->name()])->all())
                            ->descriptions(collect($tools)->mapWithKeys(fn (BotTool $tool): array => [$tool->name() => $tool->description()])->all()),
                        TextInput::make('handoff_chat_id')
                            ->label(__('Operators\' chat id'))
                            ->helperText(__('Telegram chat that is told when the bot passes a conversation to a person. A number; negative for groups.'))
                            ->regex('/^-?\d+$/')
                            ->maxLength(64),
                    ]),
            ]);
    }
}
