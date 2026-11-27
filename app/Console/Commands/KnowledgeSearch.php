<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\FindsBot;
use App\Knowledge\Retriever;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class KnowledgeSearch extends Command
{
    use FindsBot;

    protected $signature = 'knowledge:search {bot : Bot id or uuid} {query : Words to search for}';

    protected $description = 'Show what the bot\'s knowledge search finds for a question';

    public function handle(Retriever $retriever): int
    {
        $bot = $this->findBot((string) $this->argument('bot'));

        if ($bot === null) {
            return self::FAILURE;
        }

        $hits = $retriever->search($bot, (string) $this->argument('query'));

        if ($hits === []) {
            $this->warn('Nothing found.');

            return self::SUCCESS;
        }

        $this->table(['Score', 'Document', 'Passage'], array_map(static fn ($hit): array => [
            number_format($hit->score, 3),
            $hit->title,
            Str::limit(str_replace("\n", ' ', $hit->content), 90),
        ], $hits));

        return self::SUCCESS;
    }
}
