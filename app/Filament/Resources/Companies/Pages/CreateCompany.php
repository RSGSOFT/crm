<?php

declare(strict_types=1);

namespace App\Filament\Resources\Companies\Pages;

use App\Filament\Resources\Companies\CompanyResource;
use App\Filament\Support\WorkspaceScope;
use Filament\Resources\Pages\CreateRecord;

class CreateCompany extends CreateRecord
{
    protected static string $resource = CompanyResource::class;

    /**
     * A workspace the person may not manage is refused even if its id is posted by hand.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeCreate(array $data): array
    {
        $workspaceId = (int) ($data['workspace_id'] ?? array_key_first(WorkspaceScope::teachableWorkspaces()) ?? 0);

        abort_unless(WorkspaceScope::canTeach($workspaceId), 403);

        return EditCompany::editable($data) + ['workspace_id' => $workspaceId];
    }

    protected function getRedirectUrl(): string
    {
        return CompanyResource::getUrl('index');
    }
}
