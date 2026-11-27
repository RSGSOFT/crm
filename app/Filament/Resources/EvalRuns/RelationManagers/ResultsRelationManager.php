<?php

declare(strict_types=1);

namespace App\Filament\Resources\EvalRuns\RelationManagers;

use App\Enums\BotVariant;
use App\Enums\EvalVerdict;
use App\Filament\Support\WorkspaceScope;
use App\Models\EvalResult;
use Filament\Actions\Action;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/**
 * Every answer of a check, with the verdict of the checker model. A teacher can
 * say whether a verdict is right; that shows how far the checker can be trusted.
 */
class ResultsRelationManager extends RelationManager
{
    protected static string $relationship = 'results';

    public static function getTitle(Model $ownerRecord, string $pageClass): string
    {
        return __('Answers');
    }

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('eval_case_id')
            ->poll(fn (): ?string => $this->getOwnerRecord()->status->isOver() ? null : '5s')
            ->columns([
                TextColumn::make('case.title')->label(__('Question'))->wrap()->description(fn (EvalResult $record): string => (string) $record->case?->question),
                TextColumn::make('variant')
                    ->label(__('Who answered'))
                    ->badge()
                    ->formatStateUsing(fn (BotVariant $state): string => $state->label())
                    ->color(fn (BotVariant $state): string => $state === BotVariant::Draft ? 'info' : 'gray'),
                TextColumn::make('verdict')
                    ->label(__('Verdict'))
                    ->badge()
                    ->formatStateUsing(fn (EvalVerdict $state): string => $state->label())
                    ->color(fn (EvalVerdict $state): string => $state->color()),
                TextColumn::make('answer')->label(__('Answer'))->wrap()->limit(600)->placeholder('—'),
                TextColumn::make('reason')->label(__('Why'))->wrap()->placeholder('—'),
                TextColumn::make('teacher_verdict')
                    ->label(__('Your view'))
                    ->badge()
                    ->formatStateUsing(fn (EvalVerdict $state, EvalResult $record): string => $state === $record->verdict ? __('Verdict is right') : __('Verdict is wrong'))
                    ->color(fn (EvalVerdict $state, EvalResult $record): string => $state === $record->verdict ? 'success' : 'danger')
                    ->placeholder(__('not looked at')),
            ])
            ->filters([
                SelectFilter::make('variant')->label(__('Who answered'))->options([
                    BotVariant::Draft->value => BotVariant::Draft->label(),
                    BotVariant::Live->value => BotVariant::Live->label(),
                ]),
                SelectFilter::make('verdict')->label(__('Verdict'))->options([
                    EvalVerdict::Pass->value => EvalVerdict::Pass->label(),
                    EvalVerdict::Fail->value => EvalVerdict::Fail->label(),
                    EvalVerdict::Error->value => EvalVerdict::Error->label(),
                ]),
            ])
            ->recordActions([
                Action::make('right')
                    ->label(__('Verdict is right'))
                    ->color('gray')
                    ->visible(fn (EvalResult $record): bool => $this->canMark($record))
                    ->action(fn (EvalResult $record) => $this->mark($record, agrees: true)),
                Action::make('wrong')
                    ->label(__('Verdict is wrong'))
                    ->color('danger')
                    ->visible(fn (EvalResult $record): bool => $this->canMark($record))
                    ->action(fn (EvalResult $record) => $this->mark($record, agrees: false)),
            ]);
    }

    private function canMark(EvalResult $result): bool
    {
        return in_array($result->verdict, [EvalVerdict::Pass, EvalVerdict::Fail], true)
            && WorkspaceScope::canTeach($result->workspace_id);
    }

    /**
     * Records the teacher's own verdict. It does not change the check or the publish block.
     */
    private function mark(EvalResult $result, bool $agrees): void
    {
        abort_unless($this->canMark($result), 403);

        $opposite = $result->verdict === EvalVerdict::Pass ? EvalVerdict::Fail : EvalVerdict::Pass;

        $result->update(['teacher_verdict' => $agrees ? $result->verdict : $opposite]);
    }
}
