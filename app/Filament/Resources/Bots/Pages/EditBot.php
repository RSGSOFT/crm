<?php

declare(strict_types=1);

namespace App\Filament\Resources\Bots\Pages;

use App\Filament\Resources\Bots\BotResource;
use Filament\Actions\Action;
use Filament\Resources\Pages\EditRecord;
use Filament\Support\Icons\Heroicon;

class EditBot extends EditRecord
{
    protected static string $resource = BotResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('teach')
                ->label(__('Teach'))
                ->icon(Heroicon::OutlinedAcademicCap)
                ->url(fn (): string => BotResource::getUrl('teach', ['record' => $this->getRecord()])),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data['listen_voice'] = ($data['listen_voice'] ?? null) === null ? null : (string) (int) $data['listen_voice'];

        return $data;
    }

    /**
     * Empty fields mean "use the platform default", which the database stores as null.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        foreach (['model', 'max_history', 'group_reply_mode', 'handoff_chat_id'] as $field) {
            if (blank($data[$field] ?? null)) {
                $data[$field] = null;
            }
        }

        $data['listen_voice'] = blank($data['listen_voice'] ?? null) ? null : (bool) (int) $data['listen_voice'];

        $tools = array_values($data['enabled_tools'] ?? []);
        sort($tools);
        $data['enabled_tools'] = $tools;

        return $data;
    }
}
