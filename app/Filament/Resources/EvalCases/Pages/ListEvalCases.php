<?php

declare(strict_types=1);

namespace App\Filament\Resources\EvalCases\Pages;

use App\Filament\Resources\EvalCases\EvalCaseResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListEvalCases extends ListRecords
{
    protected static string $resource = EvalCaseResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
