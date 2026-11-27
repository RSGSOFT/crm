<?php

declare(strict_types=1);

namespace App\Filament\Resources\EvalRuns\Pages;

use App\Filament\Resources\EvalRuns\EvalRunResource;
use Filament\Resources\Pages\ListRecords;

class ListEvalRuns extends ListRecords
{
    protected static string $resource = EvalRunResource::class;
}
