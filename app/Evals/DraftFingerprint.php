<?php

declare(strict_types=1);

namespace App\Evals;

use App\Enums\KnowledgeStatus;
use App\Knowledge\TextNormalizer;
use App\Models\Bot;

/**
 * One hash of everything a check of the test questions depends on: the draft
 * prompt, the draft knowledge, the bot's model and tools, the questions and
 * the checker model. If any of them changes, an earlier check no longer
 * speaks for the draft and has to be run again before publishing.
 */
final class DraftFingerprint
{
    public function __construct(private readonly TextNormalizer $normalizer) {}

    public function for(Bot $bot): string
    {
        $draft = $bot->draftPrompt();

        if ($draft === null || trim((string) $draft->system_prompt) === '') {
            $draft = $bot->publishedPrompt();
        }

        $documents = [];

        foreach ($bot->knowledgeDocuments()->where('status', '!=', KnowledgeStatus::Archived)->orderBy('id')->get() as $document) {
            if ($document->archive_requested || trim((string) $document->content) === '') {
                continue;
            }

            $documents[] = $document->id.':'.$this->normalizer->checksum((string) $document->title, (string) $document->content);
        }

        $cases = [];

        foreach ($bot->evalCases()->where('is_active', true)->orderBy('id')->get() as $case) {
            $cases[] = $case->id.':'.hash('sha256', json_encode([
                $case->question, $case->criteria, $case->expected, $case->expectedToolNames(), $case->is_critical,
            ], JSON_THROW_ON_ERROR));
        }

        $tools = $bot->enabledToolNames();
        sort($tools);

        return hash('sha256', json_encode([
            'prompt' => trim((string) $draft?->system_prompt),
            'examples' => $draft?->examples ?? [],
            'documents' => $documents,
            'model' => $bot->resolvedModel(),
            'tools' => $tools,
            'cases' => $cases,
            'judge' => (string) config('bots.eval.judge_model'),
        ], JSON_THROW_ON_ERROR));
    }
}
