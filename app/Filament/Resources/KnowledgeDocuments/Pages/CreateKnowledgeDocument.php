<?php

declare(strict_types=1);

namespace App\Filament\Resources\KnowledgeDocuments\Pages;

use App\Filament\Resources\KnowledgeDocuments\KnowledgeDocumentResource;
use App\Filament\Support\WorkspaceScope;
use App\Models\Bot;
use Filament\Resources\Pages\CreateRecord;

class CreateKnowledgeDocument extends CreateRecord
{
    protected static string $resource = KnowledgeDocumentResource::class;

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
            'workspace_id' => $bot->workspace_id,
            'bot_id' => $bot->id,
            'title' => trim((string) $data['title']),
            'content' => (string) $data['content'],
            'source_type' => 'text',
            'created_by' => WorkspaceScope::user()?->id,
        ];
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return __('Saved as a draft. The bot uses it after "Make live" on its Teach page.');
    }

    protected function getRedirectUrl(): string
    {
        return KnowledgeDocumentResource::getUrl('index');
    }
}
