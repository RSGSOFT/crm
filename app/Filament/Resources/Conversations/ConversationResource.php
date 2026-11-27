<?php

declare(strict_types=1);

namespace App\Filament\Resources\Conversations;

use App\Enums\CaseStatus;
use App\Enums\ChatPurpose;
use App\Enums\ChatType;
use App\Enums\ConversationSource;
use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Resources\Conversations\Pages\ListConversations;
use App\Filament\Resources\KnowledgeDocuments\KnowledgeDocumentResource;
use App\Filament\Support\WorkspaceScope;
use App\Models\Conversation;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The real chats of the bots: groups and private chats. For now the only thing
 * set here is whether the bot listens to voice messages of one chat.
 */
class ConversationResource extends Resource
{
    protected static ?string $model = Conversation::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChatBubbleLeftRight;

    protected static ?string $slug = 'chats';

    protected static ?int $navigationSort = 5;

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
        return __('Chats');
    }

    public static function getModelLabel(): string
    {
        return __('chat');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Chats');
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('last_message_at', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->label(__('Chat'))
                    ->state(fn (Conversation $record): string => self::name($record)),
                TextColumn::make('chat_type')
                    ->label(__('Kind'))
                    ->badge()
                    ->formatStateUsing(fn (ChatType $state): string => $state === ChatType::Group ? __('Group') : __('Private')),
                TextColumn::make('purpose')
                    ->label(__('Purpose'))
                    ->formatStateUsing(fn (ChatPurpose $state): string => $state->label()),
                TextColumn::make('company.name')
                    ->label(__('Client'))
                    ->placeholder(__('not linked'))
                    ->description(fn (Conversation $record): ?string => $record->location?->name),
                TextColumn::make('bot.name')->label(__('Bot'))->sortable()->toggleable(),
                TextColumn::make('voice')
                    ->label(__('Voice messages'))
                    ->badge()
                    ->state(fn (Conversation $record): string => self::voiceLabel($record))
                    ->color(fn (Conversation $record): string => $record->listensToVoice() ? 'success' : 'gray'),
                TextColumn::make('last_message_at')->label(__('Last message'))->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('bot_id')->label(__('Bot'))->options(fn (): array => KnowledgeDocumentResource::teachableBots()),
                SelectFilter::make('chat_type')->label(__('Kind'))->options([ChatType::Group->value => __('Group'), ChatType::Private->value => __('Private')]),
            ])
            ->recordActions([
                Action::make('link')
                    ->label(__('Client'))
                    ->icon(Heroicon::OutlinedBuildingStorefront)
                    ->visible(fn (Conversation $record): bool => WorkspaceScope::canTeach($record->workspace_id))
                    ->fillForm(fn (Conversation $record): array => [
                        'purpose' => $record->purpose->value,
                        'company_id' => $record->company_id,
                        'company_location_id' => $record->company_location_id,
                    ])
                    ->schema([
                        Select::make('purpose')
                            ->label(__('What this chat is for'))
                            ->options(ChatPurpose::options())
                            ->required()
                            ->selectablePlaceholder(false)
                            ->live()
                            ->helperText(__('Tickets open only in client chats.')),
                        Select::make('company_id')
                            ->label(__('Client'))
                            ->options(fn (Conversation $record): array => CompanyResource::options($record->workspace_id))
                            ->searchable()
                            ->live()
                            ->visible(fn (Get $get): bool => $get('purpose') === ChatPurpose::Client->value)
                            ->helperText(__('One chat belongs to one company. People who write in it are counted as its employees.')),
                        Select::make('company_location_id')
                            ->label(__('Location'))
                            ->options(fn (Get $get): array => CompanyResource::locationOptions(filled($get('company_id')) ? (int) $get('company_id') : null))
                            ->visible(fn (Get $get): bool => $get('purpose') === ChatPurpose::Client->value && filled($get('company_id'))),
                    ])
                    ->action(function (Conversation $record, array $data): void {
                        abort_unless(WorkspaceScope::canTeach($record->workspace_id), 403);

                        $purpose = ChatPurpose::from((string) $data['purpose']);
                        $companyId = $purpose === ChatPurpose::Client && filled($data['company_id'] ?? null) ? (int) $data['company_id'] : null;
                        $locationId = $companyId !== null && filled($data['company_location_id'] ?? null) ? (int) $data['company_location_id'] : null;

                        abort_unless($companyId === null || array_key_exists($companyId, CompanyResource::options($record->workspace_id)), 403);
                        abort_unless($locationId === null || array_key_exists($locationId, CompanyResource::locationOptions($companyId)), 403);

                        $record->update(['purpose' => $purpose, 'company_id' => $companyId, 'company_location_id' => $locationId]);

                        // Open tickets of the chat follow it; closed ones keep the client they had.
                        $record->cases()->where('status', CaseStatus::Open)->update(['company_id' => $companyId, 'company_location_id' => $locationId]);

                        Notification::make()->title(__('Saved'))->success()->send();
                    }),
                Action::make('voice')
                    ->label(__('Voice'))
                    ->icon(Heroicon::OutlinedMicrophone)
                    ->visible(fn (Conversation $record): bool => WorkspaceScope::canTeach($record->workspace_id))
                    ->fillForm(fn (Conversation $record): array => [
                        'listen_voice' => $record->listen_voice === null ? 'bot' : ($record->listen_voice ? '1' : '0'),
                    ])
                    ->schema([
                        Select::make('listen_voice')
                            ->label(__('Voice messages in this chat'))
                            ->options(['bot' => __('As set for the bot'), '1' => __('Listen: turn them into text'), '0' => __('Do not listen')])
                            ->required()
                            ->selectablePlaceholder(false)
                            ->helperText(__('Each recording is sent to NeuronAI and costs 1 so\'m per second. In a group this covers every voice message, also those the bot does not answer.')),
                    ])
                    ->action(function (Conversation $record, array $data): void {
                        abort_unless(WorkspaceScope::canTeach($record->workspace_id), 403);

                        $record->update([
                            'listen_voice' => match ((string) $data['listen_voice']) {
                                '1' => true,
                                '0' => false,
                                default => null,
                            },
                        ]);

                        Notification::make()->title(__('Saved'))->success()->send();
                    }),
            ]);
    }

    public static function name(Conversation $conversation): string
    {
        return $conversation->title
            ?: ($conversation->contact?->displayName() ?? __('Chat :id', ['id' => $conversation->external_chat_id]));
    }

    public static function voiceLabel(Conversation $conversation): string
    {
        $state = $conversation->listensToVoice() ? __('Listens') : __('Does not listen');

        return $conversation->listen_voice === null ? $state.' '.__('(as the bot)') : $state;
    }

    public static function getEloquentQuery(): Builder
    {
        return WorkspaceScope::apply(parent::getEloquentQuery())
            ->where('source', ConversationSource::Live)
            ->with(['bot', 'contact', 'company', 'location']);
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
            'index' => ListConversations::route('/'),
        ];
    }
}
