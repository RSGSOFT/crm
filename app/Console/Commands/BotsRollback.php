<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Console\Commands\Concerns\FindsBot;
use App\Models\BotRelease;
use App\Releases\Exceptions\NothingToRollBack;
use App\Releases\ReleaseManager;
use Illuminate\Console\Command;

class BotsRollback extends Command
{
    use FindsBot;

    protected $signature = 'bots:rollback {bot : Bot id or uuid}
        {--to= : Number of the release to return to; the one before the live release when omitted}
        {--note= : Why the release was rolled back}
        {--list : Only list the releases}';

    protected $description = 'Return a bot to the prompt and knowledge of an earlier release';

    public function handle(ReleaseManager $releases): int
    {
        $bot = $this->findBot((string) $this->argument('bot'));

        if ($bot === null) {
            return self::FAILURE;
        }

        if ($this->option('list')) {
            $this->table(['Release', 'Kind', 'Prompt version', 'Documents', 'When', 'Note'], $bot->releases()
                ->with('promptVersion:id,version')
                ->orderByDesc('number')
                ->limit(30)
                ->get()
                ->map(fn (BotRelease $release): array => [
                    $release->number.($release->id === $bot->current_release_id ? ' (live)' : ''),
                    $release->kind->value,
                    $release->promptVersion?->version,
                    count($release->knowledge ?? []),
                    (string) $release->created_at,
                    $release->note,
                ])->all());

            return self::SUCCESS;
        }

        $to = null;

        if ($this->option('to') !== null) {
            $to = $bot->releases()->where('number', (int) $this->option('to'))->first();

            if ($to === null) {
                $this->error("Release {$this->option('to')} not found for this bot. See: php artisan bots:rollback {$bot->id} --list");

                return self::FAILURE;
            }
        }

        try {
            $release = $releases->rollback($bot, $to, note: $this->option('note'));
        } catch (NothingToRollBack $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $this->info("Bot #{$bot->id} is back at release {$release->restoredRelease?->number} (recorded as release {$release->number}). Drafts were kept.");

        return self::SUCCESS;
    }
}
