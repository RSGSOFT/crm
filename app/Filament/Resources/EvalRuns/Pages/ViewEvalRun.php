<?php

declare(strict_types=1);

namespace App\Filament\Resources\EvalRuns\Pages;

use App\Filament\Resources\Bots\BotResource;
use App\Filament\Resources\EvalRuns\EvalRunResource;
use App\Models\EvalRun;
use Filament\Actions\Action;
use Filament\Resources\Pages\ViewRecord;
use Illuminate\Contracts\Support\Htmlable;

class ViewEvalRun extends ViewRecord
{
    protected static string $resource = EvalRunResource::class;

    public function getTitle(): string|Htmlable
    {
        /** @var EvalRun $run */
        $run = $this->getRecord();

        return __('Check #:id: :bot', ['id' => $run->id, 'bot' => (string) $run->bot?->name]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('teach')
                ->label(__('Back to Teach'))
                ->color('gray')
                ->visible(fn (): bool => $this->getRecord()->bot !== null && BotResource::canEdit($this->getRecord()->bot))
                ->url(fn (): string => BotResource::getUrl('teach', ['record' => $this->getRecord()->bot])),
        ];
    }
}
