<?php

declare(strict_types=1);

namespace App\Agent;

use App\Llm\Data\SystemBlock;
use App\Models\BotPromptVersion;
use App\Models\Conversation;
use Illuminate\Support\Facades\File;

/**
 * Builds the system prompt in three layers:
 *   1. platform rules           (same for every bot)
 *   2. the bot's published prompt (changes only on publish)
 *   3. dynamic context          (date, contact, summary)
 *
 * Layers 1 and 2 are stable, so the cache breakpoint sits after layer 2.
 */
final class PromptBuilder
{
    /**
     * @return list<SystemBlock>
     */
    public function build(BotPromptVersion $version, Conversation $conversation): array
    {
        return [
            new SystemBlock($this->platformRules()),
            new SystemBlock($this->botPrompt($version), cacheBreakpoint: true),
            new SystemBlock($this->dynamicContext($conversation)),
        ];
    }

    private function platformRules(): string
    {
        return trim(File::get((string) config('bots.agent.platform_rules_path')));
    }

    private function botPrompt(BotPromptVersion $version): string
    {
        $prompt = trim((string) $version->system_prompt);
        $examples = [];

        foreach ($version->examples ?? [] as $example) {
            if (filled($example['user'] ?? null) && filled($example['assistant'] ?? null)) {
                $examples[] = "<example>\nUser: {$example['user']}\nAssistant: {$example['assistant']}\n</example>";
            }
        }

        if ($examples !== []) {
            $prompt .= "\n\nExamples of good replies:\n".implode("\n", $examples);
        }

        return $prompt;
    }

    private function dynamicContext(Conversation $conversation): string
    {
        $now = now((string) config('bots.timezone'));
        $lines = [
            'Current context:',
            '- Date and time: '.$now->format('Y-m-d H:i').' ('.$now->englishDayOfWeek.', '.$now->timezoneName.')',
        ];

        if ($conversation->isGroup()) {
            $lines[] = '- Chat: group'.(filled($conversation->title) ? ' "'.$conversation->title.'"' : '');
        } elseif ($conversation->contact !== null) {
            $contact = $conversation->contact;
            $lines[] = '- Person: '.$contact->displayName()
                .(filled($contact->language_code) ? ', app language '.$contact->language_code : '')
                .(filled($contact->phone) ? ', phone '.$contact->phone : '');
        }

        if (filled($conversation->summary)) {
            $lines[] = '- Summary of the earlier conversation: '.$conversation->summary;
        }

        return implode("\n", $lines);
    }
}
