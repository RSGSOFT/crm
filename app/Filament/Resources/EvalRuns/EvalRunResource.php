<?php

declare(strict_types=1);

namespace App\Filament\Resources\EvalRuns;

use App\Enums\EvalRunStatus;
use App\Evals\DraftFingerprint;
use App\Evals\RunSummary;
use App\Filament\Resources\EvalRuns\Pages\ListEvalRuns;
use App\Filament\Resources\EvalRuns\Pages\ViewEvalRun;
use App\Filament\Resources\EvalRuns\RelationManagers\ResultsRelationManager;
use App\Filament\Resources\KnowledgeDocuments\KnowledgeDocumentResource;
use App\Filament\Support\WorkspaceScope;
use App\Models\EvalResult;
use App\Models\EvalRun;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * The checks of the test questions. A check is started from a bot's Teach page
 * and only read here.
 */
class EvalRunResource extends Resource
{
    protected static ?string $model = EvalRun::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBeaker;

    public static function getNavigationLabel(): string
    {
        return __('Checks');
    }

    public static function getModelLabel(): string
    {
        return __('check');
    }

    public static function getPluralModelLabel(): string
    {
        return __('Checks');
    }

    protected static ?string $modelLabel = 'check';

    protected static ?string $slug = 'checks';

    protected static ?int $navigationSort = 4;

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

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make(__('Result'))
                    ->schema([
                        TextEntry::make('headline')
                            ->hiddenLabel()
                            ->state(fn (EvalRun $record): string => self::headline($record)),
                        TextEntry::make('blockers')
                            ->label(__('Why these changes cannot go live'))
                            ->state(fn (EvalRun $record): array => self::blockers($record))
                            ->listWithLineBreaks()
                            ->bulleted()
                            ->color('danger')
                            ->visible(fn (EvalRun $record): bool => self::blockers($record) !== []),
                        TextEntry::make('fixed')
                            ->label(__('Fixed by the draft'))
                            ->state(fn (EvalRun $record): array => RunSummary::of($record)->fixed)
                            ->listWithLineBreaks()
                            ->bulleted()
                            ->color('success')
                            ->visible(fn (EvalRun $record): bool => RunSummary::of($record)->fixed !== []),
                        TextEntry::make('stale')
                            ->hiddenLabel()
                            ->state(__('The bot, its knowledge or the questions were edited after this check. Run a new check before publishing.'))
                            ->color('warning')
                            ->visible(fn (EvalRun $record): bool => $record->status === EvalRunStatus::Finished && ! self::isCurrent($record)),
                    ]),

                Section::make(__('Details'))
                    ->columns(3)
                    ->collapsed()
                    ->schema([
                        TextEntry::make('bot.name')->label(__('Bot')),
                        TextEntry::make('bot_model')->label(__('Bot model')),
                        TextEntry::make('judge_model')->label(__('Checker model')),
                        TextEntry::make('starter.name')->label(__('Started by'))->placeholder(__('console')),
                        TextEntry::make('created_at')->label(__('Started'))->dateTime('Y-m-d H:i', (string) config('bots.timezone')),
                        TextEntry::make('tokens')
                            ->label(__('Tokens used'))
                            ->state(fn (EvalRun $record): string => __(':in in, :out out', ['in' => number_format($record->tokens_in), 'out' => number_format($record->tokens_out)])),
                        TextEntry::make('agreement')
                            ->label(__('How often the checker agrees with the teacher'))
                            ->state(fn (EvalRun $record): string => self::agreement($record))
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('id')->label(__('Check'))->prefix('#')->sortable(),
                TextColumn::make('bot.name')->label(__('Bot'))->sortable(),
                TextColumn::make('status')
                    ->label(__('Status'))
                    ->badge()
                    ->formatStateUsing(fn (EvalRunStatus $state): string => $state->label())
                    ->color(fn (EvalRunStatus $state): string => match ($state) {
                        EvalRunStatus::Finished => 'success',
                        EvalRunStatus::Failed => 'danger',
                        default => 'warning',
                    }),
                TextColumn::make('headline')->label(__('Result'))->state(fn (EvalRun $record): string => self::headline($record))->wrap(),
                TextColumn::make('created_at')->label(__('Started'))->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('bot_id')->label(__('Bot'))->options(fn (): array => KnowledgeDocumentResource::teachableBots()),
            ])
            ->recordActions([
                ViewAction::make(),
            ]);
    }

    public static function headline(EvalRun $run): string
    {
        return match ($run->status) {
            EvalRunStatus::Finished => RunSummary::of($run)->headline(),
            EvalRunStatus::Failed => __('Stopped before the end: :error', ['error' => $run->error]),
            default => __('Running: :done of :total answers judged. This page shows the result when it ends; reload it in a minute.', ['done' => $run->done, 'total' => $run->total]),
        };
    }

    /**
     * @return list<string>
     */
    public static function blockers(EvalRun $run): array
    {
        return $run->status === EvalRunStatus::Finished ? RunSummary::of($run)->blockers() : [];
    }

    public static function isCurrent(EvalRun $run): bool
    {
        return $run->bot !== null && app(DraftFingerprint::class)->for($run->bot) === $run->fingerprint;
    }

    /**
     * Share of the latest verdicts a teacher looked at in which the checker model was right.
     */
    public static function agreement(EvalRun $run): string
    {
        $sample = (int) config('bots.eval.agreement_sample');
        $marked = EvalResult::where('bot_id', $run->bot_id)->whereNotNull('teacher_verdict')->orderByDesc('updated_at')->limit($sample)->get();

        if ($marked->count() < $sample) {
            return __('Not enough verdicts looked at yet: :count of :sample. Mark verdicts in the table below as right or wrong.', ['count' => $marked->count(), 'sample' => $sample]);
        }

        $agreed = $marked->filter(fn (EvalResult $result): bool => $result->teacher_verdict === $result->verdict)->count();
        $percent = (int) round($agreed * 100 / $marked->count());
        $enough = $percent >= (int) config('bots.eval.agreement_min');

        return __(':percent% of the last :count looked-at verdicts.', ['percent' => $percent, 'count' => $marked->count()])
            .($enough ? '' : ' '.__('This is too low: set a stronger checker model (BOTS_JUDGE_MODEL).'));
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

    public static function getRelations(): array
    {
        return [
            ResultsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListEvalRuns::route('/'),
            'view' => ViewEvalRun::route('/{record}'),
        ];
    }
}
