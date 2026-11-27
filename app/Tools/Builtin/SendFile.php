<?php

declare(strict_types=1);

namespace App\Tools\Builtin;

use App\Channels\ChannelManager;
use App\Channels\Data\OutgoingFile;
use App\Channels\Data\OutgoingMessage;
use App\Channels\Exceptions\ChannelException;
use App\Models\File;
use App\Tools\BotTool;
use App\Tools\ToolContext;
use App\Tools\ToolResult;
use Illuminate\Database\Eloquent\Builder;

/**
 * Sends one of the files prepared for the bot (price list, catalogue, form) into the chat.
 */
final class SendFile implements BotTool
{
    private const int LISTED_FILES = 20;

    private const int SEARCHED_FILES = 200;

    public function __construct(private readonly ChannelManager $channels) {}

    public function name(): string
    {
        return 'send_file';
    }

    public function description(): string
    {
        return 'Send the person one of the prepared files of the business (price list, catalogue, form, instruction). '
            .'Call it when the person asks for such a file or when a file answers the question better than text. '
            .'Give the file name; if the name is not known to you, call with your best guess and the tool will list the files that exist.';
    }

    public function schema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'name' => [
                    'type' => 'string',
                    'description' => 'Name of the file to send, for example "Прайс-лист".',
                ],
            ],
            'required' => ['name'],
        ];
    }

    public function hasSideEffects(): bool
    {
        return true;
    }

    public function handle(array $input, ToolContext $context): ToolResult
    {
        $name = is_string($input['name'] ?? null) ? trim($input['name']) : '';
        $file = $name === '' ? null : $this->find($context, $name);

        if ($file === null) {
            return ToolResult::error($this->available($context));
        }

        if (blank($file->telegram_file_id)) {
            return ToolResult::error("The file \"{$file->name}\" is not available. Tell the person you cannot send it now.");
        }

        try {
            $this->channels->for($context->bot)->send($context->bot, new OutgoingMessage(
                chatId: (string) $context->conversation->external_chat_id,
                text: '',
                file: new OutgoingFile((string) $file->telegram_file_id),
            ));
        } catch (ChannelException $exception) {
            report($exception);

            return ToolResult::error("The file \"{$file->name}\" could not be sent. Tell the person there is a technical problem.");
        }

        return ToolResult::ok("The file \"{$file->name}\" was sent to the person.", ['file_id' => $file->id]);
    }

    private function find(ToolContext $context, string $name): ?File
    {
        // Compared in PHP: database case folding of Cyrillic differs between MySQL and SQLite.
        $files = $this->files($context)->orderBy('id')->limit(self::SEARCHED_FILES)->get();
        $needle = mb_strtolower($name);

        $exact = $files->first(static fn (File $file): bool => mb_strtolower((string) $file->name) === $needle);

        if ($exact !== null) {
            return $exact;
        }

        $similar = $files->filter(static fn (File $file): bool => str_contains(mb_strtolower((string) $file->name), $needle));

        return $similar->count() === 1 ? $similar->first() : null;
    }

    private function available(ToolContext $context): string
    {
        $files = $this->files($context)->orderBy('name')->limit(self::LISTED_FILES)->get();

        if ($files->isEmpty()) {
            return 'There are no files to send. Tell the person you have no such file.';
        }

        $lines = ['No file with exactly this name. Files that exist (call again with one of these names):'];

        foreach ($files as $file) {
            $lines[] = '- '.$file->name.(filled($file->description) ? ' — '.$file->description : '');
        }

        return implode("\n", $lines);
    }

    /**
     * Files of this bot and files its workspace shares with every bot.
     *
     * @return Builder<File>
     */
    private function files(ToolContext $context): Builder
    {
        return File::query()
            ->where('workspace_id', $context->bot->workspace_id)
            ->where(function (Builder $query) use ($context): void {
                $query->where('bot_id', $context->bot->id)->orWhereNull('bot_id');
            });
    }
}
