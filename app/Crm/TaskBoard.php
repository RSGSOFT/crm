<?php

declare(strict_types=1);

namespace App\Crm;

use App\Channels\ChannelManager;
use App\Channels\Data\ActionReply;
use App\Channels\Data\IncomingAction;
use App\Channels\Data\OutgoingButton;
use App\Channels\Data\OutgoingMessage;
use App\Enums\ChatPurpose;
use App\Enums\ConversationSource;
use App\Models\Bot;
use App\Models\Contact;
use App\Models\Conversation;
use App\Models\Task;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The tasks of the accounting group, as the group sees them in the channel: a new task is
 * told under the request with the buttons "Done" and "Not yet"; while tasks are open, one
 * message listing all of them is repeated in the accountant's working hours; only a person
 * whose role does the accounting may answer.
 */
final class TaskBoard
{
    public const string HANDLER = 'task';

    /** At most this many "done" buttons fit in the one row under the reminder. */
    private const int REMINDER_BUTTONS = 5;

    public function __construct(private readonly ChannelManager $channels) {}

    /**
     * Tells the group about a new task, as a reply to the request.
     */
    public function announce(Task $task): bool
    {
        $task->loadMissing(['bot', 'conversation', 'message', 'company', 'requestedBy']);

        $bot = $task->bot;
        $chat = $task->conversation;

        if ($bot === null || $chat === null || ! $bot->is_active || $chat->isSandbox()) {
            return false;
        }

        $locale = $this->locale();

        try {
            $sent = $this->channels->for($bot)->send($bot, new OutgoingMessage(
                chatId: (string) $chat->external_chat_id,
                text: '📌 '.__('Task #:id for the accountant', ['id' => $task->id], $locale)."\n".$this->line($task, $locale, numbered: false),
                replyToMessageId: $task->message?->external_message_id,
                buttons: [
                    new OutgoingButton('✅ '.__('Done', [], $locale), self::HANDLER.':'.$task->id.':done'),
                    new OutgoingButton('⏳ '.__('Not yet', [], $locale), self::HANDLER.':'.$task->id.':later'),
                ],
            ));
        } catch (Throwable $exception) {
            Log::warning('Could not tell the group about a new task', ['task' => $task->id, 'error' => $exception->getMessage()]);

            return false;
        }

        $task->update(['announcement_message_id' => $sent->externalMessageId]);

        return true;
    }

    /**
     * Reminds every accounting group that has open tasks and was not reminded for a while.
     * Nothing is sent outside the accountant's working hours.
     *
     * @return int how many reminders were sent
     */
    public function remindDue(): int
    {
        $every = (int) config('bots.tasks.remind_minutes');

        if ($every <= 0 || ! self::isOpen(now())) {
            return 0;
        }

        $sent = 0;

        Conversation::query()
            ->where('source', ConversationSource::Live)
            ->where('purpose', ChatPurpose::Accounting)
            ->where(fn ($query) => $query->whereNull('tasks_reminded_at')->orWhere('tasks_reminded_at', '<=', now()->subMinutes($every)))
            // A task that was just told to the group is not repeated at once.
            ->whereIn('id', Task::query()->select('conversation_id')->where('status', Task::OPEN)->where('created_at', '<=', now()->subMinutes($every)))
            ->with('bot')
            ->orderBy('id')
            ->limit(20)
            ->get()
            ->each(function (Conversation $chat) use (&$sent): void {
                $sent += $this->remind($chat) ? 1 : 0;
            });

        return $sent;
    }

    /**
     * Sends the list of open tasks to the group and removes the previous list, so the group holds one.
     */
    public function remind(Conversation $chat): bool
    {
        $bot = $chat->bot;
        $previous = $chat->tasks_reminder_message_id;
        $tasks = Task::where('conversation_id', $chat->id)->where('status', Task::OPEN)->with(['company', 'requestedBy'])->orderBy('id')->limit(30)->get();

        if ($bot === null || ! $bot->is_active) {
            return false;
        }

        // Marked before sending: a failed send must not make the bot try again every minute.
        $chat->update(['tasks_reminded_at' => now(), 'tasks_reminder_message_id' => null]);

        if (filled($previous)) {
            $this->channels->for($bot)->delete($bot, (string) $chat->external_chat_id, (string) $previous);
        }

        if ($tasks->isEmpty()) {
            return false;
        }

        $locale = $this->locale();
        $who = $this->accountants($chat);
        $text = '⏰ '.($who === '' ? '' : $who.' ').__('Open tasks for the accountant: :count', ['count' => $tasks->count()], $locale)
            ."\n\n".$tasks->map(fn (Task $task): string => $this->line($task, $locale))->implode("\n");

        try {
            $sent = $this->channels->for($bot)->send($bot, new OutgoingMessage(
                chatId: (string) $chat->external_chat_id,
                text: mb_substr($text, 0, 3900),
                buttons: $tasks->take(self::REMINDER_BUTTONS)
                    ->map(fn (Task $task): OutgoingButton => new OutgoingButton('✅ #'.$task->id, self::HANDLER.':'.$task->id.':done'))->all(),
            ));
        } catch (Throwable $exception) {
            Log::warning('Could not remind the group about its tasks', ['chat' => $chat->id, 'error' => $exception->getMessage()]);

            return false;
        }

        $chat->update(['tasks_reminder_message_id' => $sent->externalMessageId]);

        return true;
    }

    /**
     * A person pressed "Done" or "Not yet". Only a person whose role does the accounting is heard.
     */
    public function answer(Bot $bot, IncomingAction $action): ?ActionReply
    {
        [$taskId, $choice] = $action->arguments() + [null, null];

        $task = Task::where('bot_id', $bot->id)->with(['conversation', 'company', 'requestedBy'])->find((int) $taskId);

        if ($task === null || $task->conversation?->external_chat_id !== $action->chatId || ! in_array($choice, ['done', 'later'], true)) {
            return null;
        }

        $locale = $this->locale();
        $presser = Contact::where('bot_id', $bot->id)->where('external_id', $action->sender->externalId)->with('position')->first();

        if (! $presser?->doesAccounting()) {
            return new ActionReply(__('Only the accountant can answer this.', [], $locale));
        }

        if (! $task->isOpen()) {
            return new ActionReply(__('This task is already done.', [], $locale));
        }

        if ($choice === 'later') {
            $task->update(['not_yet_at' => now()]);

            return new ActionReply(__('Noted: not yet. I will remind you again.', [], $locale));
        }

        $task->update(['status' => Task::DONE, 'done_at' => now(), 'done_by_contact_id' => $presser->id]);

        $done = '✅ '.__('Task #:id is done', ['id' => $task->id], $locale)."\n".$this->line($task, $locale, numbered: false)
            ."\n".__('Done by: :name', ['name' => $presser->displayName()], $locale);

        // Pressed under the reminder: the list is sent again without this task, and the task's own message stays as it is.
        if ($action->messageId !== '' && $action->messageId === (string) $task->conversation->tasks_reminder_message_id) {
            $this->remind($task->conversation);

            return new ActionReply(__('Done. Thank you!', [], $locale));
        }

        return new ActionReply(__('Done. Thank you!', [], $locale), $done);
    }

    /**
     * Whether the accountant is at work at this moment (config bots.tasks, in the timezone of the platform).
     */
    public static function isOpen(CarbonInterface $moment): bool
    {
        $local = CarbonImmutable::instance($moment)->setTimezone((string) config('bots.timezone'));

        // ISO numbers: 1 is Monday, 7 is Sunday.
        if (! in_array($local->dayOfWeekIso, array_map('intval', (array) config('bots.tasks.days')), true)) {
            return false;
        }

        return $local->gte($local->setTimeFromTimeString((string) config('bots.tasks.from')))
            && $local->lt($local->setTimeFromTimeString((string) config('bots.tasks.to')));
    }

    /**
     * One task as one line: what, for which client, who asked, since when.
     */
    private function line(Task $task, string $locale, bool $numbered = true): string
    {
        $line = ($numbered ? '#'.$task->id.' ' : '').Task::kindLabel((string) $task->kind, $locale).': '.$task->title;

        if ($task->clientLabel() !== '') {
            $line .= ' — '.$task->clientLabel();
        }

        if ($task->requestedBy !== null) {
            $line .= '. '.__('Asked by: :name', ['name' => $task->requestedBy->displayName()], $locale);
        }

        if ($numbered) {
            // Always the exact day and hour, never "yesterday".
            $line .= ', '.$task->created_at?->timezone((string) config('bots.timezone'))->format('d.m H:i');

            if ($task->not_yet_at !== null) {
                $line .= ' ⏳';
            }
        }

        return $line;
    }

    /**
     * The accountants who wrote in this group and have a username, to be mentioned in the reminder.
     */
    private function accountants(Conversation $chat): string
    {
        /** @var Collection<int, Contact> $people */
        $people = Contact::where('bot_id', $chat->bot_id)
            ->whereNotNull('username')
            ->whereHas('position', fn ($query) => $query->where('does_accounting', true)->where('is_active', true))
            ->limit(5)
            ->get();

        return $people->filter(fn (Contact $contact): bool => $contact->isStaff())
            ->map(fn (Contact $contact): string => '@'.$contact->username)->implode(' ');
    }

    /**
     * The language of what the bot writes to our own group.
     */
    private function locale(): string
    {
        return (string) config('app.locale');
    }
}
