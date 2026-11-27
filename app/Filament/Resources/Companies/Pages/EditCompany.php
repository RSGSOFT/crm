<?php

declare(strict_types=1);

namespace App\Filament\Resources\Companies\Pages;

use App\Filament\Resources\Companies\CompanyResource;
use Filament\Resources\Pages\EditRecord;

class EditCompany extends EditRecord
{
    protected static string $resource = CompanyResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        return self::editable($data);
    }

    /**
     * The fields a person may change. The workspace is set once, on creation.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function editable(array $data): array
    {
        return [
            'name' => trim((string) $data['name']),
            'phone' => filled($data['phone'] ?? null) ? trim((string) $data['phone']) : null,
            'notes' => filled($data['notes'] ?? null) ? trim((string) $data['notes']) : null,
        ];
    }

    protected function getRedirectUrl(): string
    {
        return CompanyResource::getUrl('index');
    }
}
