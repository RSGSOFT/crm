<?php

declare(strict_types=1);

namespace App\Filament\Resources\EvalCases\Pages;

use App\Filament\Resources\EvalCases\EvalCaseResource;
use App\Filament\Support\WorkspaceScope;
use App\Models\Bot;
use Filament\Resources\Pages\CreateRecord;

class CreateEvalCase extends CreateRecord
{
    protected static string $resource = EvalCaseResource::class;

    /**
     * The workspace comes from the chosen bot, never from the form; a bot the
     * person may not teach is refused even if its id is posted by hand.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $bot = Bot::find((int) ($data['bot_id'] ?? 0));

        abort_unless($bot !== null && WorkspaceScope::canTeach($bot->workspace_id), 403);

        return [
            ...EditEvalCase::editable($data),
            'workspace_id' => $bot->workspace_id,
            'bot_id' => $bot->id,
            'source' => 'manual',
            'created_by' => WorkspaceScope::user()?->id,
        ];
    }

    protected function getRedirectUrl(): string
    {
        return EvalCaseResource::getUrl('index');
    }
}
