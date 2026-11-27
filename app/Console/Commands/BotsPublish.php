<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\FindsBot;
use App\Releases\Exceptions\NothingToPublish;
use App\Releases\Exceptions\PublishBlocked;
use App\Releases\ReleaseManager;
use Illuminate\Console\Command;

class BotsPublish extends Command
{
    use FindsBot;

    protected $signature = 'bots:publish {bot : Bot id or uuid}
        {--note= : Why this release was made}
        {--force= : Publish although the test questions block it; give the reason, it is recorded}
        {--dry-run : Only show what would go live}';

    protected $description = 'Make the draft prompt and the edited knowledge of a bot live as one release';

    public function handle(ReleaseManager $releases): int
    {
        $bot = $this->findBot((string) $this->argument('bot'));

        if ($bot === null) {
            return self::FAILURE;
        }

        $changes = $releases->changes($bot);

        if ($changes->isEmpty()) {
            $this->line('Nothing to publish: the live bot already has every change.');

            return self::SUCCESS;
        }

        if ($changes->prompt !== null) {
            $this->line("Prompt: draft version {$changes->prompt->version}");
        }

        foreach ($changes->toPublish as $document) {
            $this->line("Knowledge, new or changed: {$document->title}");
        }

        foreach ($changes->toArchive as $document) {
            $this->line("Knowledge, removed from search: {$document->title}");
        }

        if ($this->option('dry-run')) {
            return self::SUCCESS;
        }

        try {
            $release = $releases->publish($bot, note: $this->option('note'), overrideReason: $this->option('force'));
        } catch (NothingToPublish $exception) {
            $this->line($exception->getMessage());

            return self::SUCCESS;
        } catch (PublishBlocked $exception) {
            $this->error('Not published: the test questions block it.');

            foreach ($exception->decision->reasons as $reason) {
                $this->line(' - '.$reason);
            }

            $this->line("Run the check: php artisan bots:eval {$bot->id}");
            $this->line('Or publish anyway with a written reason: --force="why"');

            return self::FAILURE;
        }

        $this->info("Release {$release->number} is live for bot #{$bot->id}. Undo with: php artisan bots:rollback {$bot->id}");

        return self::SUCCESS;
    }
}
