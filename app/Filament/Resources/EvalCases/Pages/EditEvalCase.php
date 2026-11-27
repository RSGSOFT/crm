<?php

declare(strict_types=1);

namespace App\Filament\Resources\EvalCases\Pages;

use App\Filament\Resources\EvalCases\EvalCaseResource;
use App\Tools\BotTool;
use App\Tools\ToolRegistry;
use Filament\Resources\Pages\EditRecord;

class EditEvalCase extends EditRecord
{
    protected static string $resource = EvalCaseResource::class;

    /**
     * The fields a teacher may set. The bot and the workspace of a question never move.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function editable(array $data): array
    {
        $known = array_map(static fn (BotTool $tool): string => $tool->name(), app(ToolRegistry::class)->all());
        $tools = array_values(array_intersect($known, (array) ($data['expected_tools'] ?? [])));

        return [
            'title' => trim((string) $data['title']),
            'question' => trim((string) $data['question']),
            'criteria' => trim((string) $data['criteria']),
            'expected' => filled($data['expected'] ?? null) ? trim((string) $data['expected']) : null,
            'expected_tools' => $tools === [] ? null : $tools,
            'is_critical' => (bool) ($data['is_critical'] ?? false),
            'is_active' => (bool) ($data['is_active'] ?? true),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        return self::editable($data);
    }

    protected function getHeaderActions(): array
    {
        return [];
    }

    protected function getRedirectUrl(): ?string
    {
        return EvalCaseResource::getUrl('index');
    }
}
