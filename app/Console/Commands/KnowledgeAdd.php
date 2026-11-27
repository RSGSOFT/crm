<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\FindsBot;
use App\Enums\KnowledgeStatus;
use App\Knowledge\Indexer;
use App\Models\KnowledgeDocument;
use App\Releases\Exceptions\NothingToPublish;
use App\Releases\Exceptions\PublishBlocked;
use App\Releases\ReleaseManager;
use Illuminate\Console\Command;

class KnowledgeAdd extends Command
{
    use FindsBot;

    private const array EXTENSIONS = ['txt', 'md'];

    protected $signature = 'knowledge:add {bot : Bot id or uuid}
        {path : Text file (.txt or .md, UTF-8) with the document}
        {--title= : Document title; the file name when omitted}
        {--publish : Make it live at once (publishes every pending change of the bot)}
        {--shared : Make the document visible to every bot of the workspace; goes live at once}';

    protected $description = 'Add a text document to a bot\'s knowledge base, or replace the one with the same title';

    public function handle(Indexer $indexer, ReleaseManager $releases): int
    {
        $bot = $this->findBot((string) $this->argument('bot'));

        if ($bot === null) {
            return self::FAILURE;
        }

        $path = (string) $this->argument('path');

        if (! is_file($path) || ! is_readable($path)) {
            $this->error("File not found or not readable: {$path}");

            return self::FAILURE;
        }

        if (! in_array(strtolower(pathinfo($path, PATHINFO_EXTENSION)), self::EXTENSIONS, true)) {
            $this->error('Only .txt and .md files are supported.');

            return self::FAILURE;
        }

        $content = (string) file_get_contents($path);

        if (! mb_check_encoding($content, 'UTF-8')) {
            $this->error('The file is not UTF-8. Save it as UTF-8 and try again.');

            return self::FAILURE;
        }

        if (trim($content) === '') {
            $this->error('The file is empty.');

            return self::FAILURE;
        }

        $title = trim((string) ($this->option('title') ?: pathinfo($path, PATHINFO_FILENAME)));

        $shared = (bool) $this->option('shared');

        $document = KnowledgeDocument::firstOrNew([
            'workspace_id' => $bot->workspace_id,
            'bot_id' => $shared ? null : $bot->id,
            'title' => $title,
        ]);
        $verb = $document->exists ? 'replaced' : 'added';

        $document->fill([
            'source_type' => 'text',
            'source_path' => basename($path),
            'content' => $content,
            'archive_requested' => false,
        ]);

        if ($document->status === KnowledgeStatus::Archived) {
            $document->status = KnowledgeStatus::Draft;
        }

        $document->save();

        if ($shared) {
            // Shared documents belong to no single bot, so they are outside releases and go live at once.
            $chunks = $indexer->index($document);
            $this->info("Shared document #{$document->id} \"{$title}\" {$verb} and live for every bot of the workspace: {$chunks} passage(s).");
        } elseif ($this->option('publish')) {
            try {
                $release = $releases->publish($bot, note: "knowledge:add {$title}");
                $this->info("Document #{$document->id} \"{$title}\" {$verb} and published in release {$release->number}.");
            } catch (NothingToPublish) {
                $this->info("Document #{$document->id} \"{$title}\" is unchanged; nothing to publish.");
            } catch (PublishBlocked) {
                $this->warn("Document #{$document->id} \"{$title}\" {$verb} as a draft, but not published: this bot has test questions.");
                $this->line("Run the check, then publish: php artisan bots:eval {$bot->id} && php artisan bots:publish {$bot->id}");
            }
        } else {
            $this->info("Document #{$document->id} \"{$title}\" {$verb} as a draft. The bot will use it after: php artisan bots:publish {$bot->id}");
        }

        if (! in_array('search_knowledge', $bot->enabledToolNames(), true)) {
            $this->warn("The bot cannot search yet. Run: php artisan bots:configure {$bot->id} --tools=search_knowledge");
        }

        return self::SUCCESS;
    }
}
