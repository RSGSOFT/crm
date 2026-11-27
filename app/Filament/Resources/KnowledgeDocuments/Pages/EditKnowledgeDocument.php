<?php

declare(strict_types=1);

namespace App\Filament\Resources\KnowledgeDocuments\Pages;

use App\Enums\KnowledgeStatus;
use App\Filament\Resources\KnowledgeDocuments\KnowledgeDocumentResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditKnowledgeDocument extends EditRecord
{
    protected static string $resource = KnowledgeDocumentResource::class;

    protected function getHeaderActions(): array
    {
        return [
            DeleteAction::make()->visible(fn (): bool => KnowledgeDocumentResource::canDelete($this->getRecord())),
        ];
    }

    /**
     * Only the title and the text can change here. The bot and the workspace of a document never move.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        $changes = [
            'title' => trim((string) $data['title']),
            'content' => (string) $data['content'],
        ];

        // Editing a removed document brings it back as a draft for the next release.
        if ($this->getRecord()->status === KnowledgeStatus::Archived) {
            $changes['status'] = KnowledgeStatus::Draft;
        }

        return $changes;
    }

    protected function getSavedNotificationTitle(): ?string
    {
        return __('Draft saved. The bot uses the new text after "Make live" on its Teach page.');
    }
}
