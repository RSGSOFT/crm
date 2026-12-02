<?php

use App\Crm\EmployeeNotes;
use App\Crm\SolvedQuestion;
use App\Crm\StaffReports;
use App\Crm\TaskBoard;
use App\Crm\TaskFinder;
use App\Crm\TicketReporter;
use App\Crm\TicketSorter;
use App\Crm\TicketTracker;
use App\Evals\EvalRunner;
use App\Speech\VoiceBacklog;
use App\Support\Platform\TaskMonitor;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schedule;

/*
| The hosting runs only `* * * * * php artisan schedule:run`.
| Tasks are closures (Schedule::call), so they run in-process and do not
| need proc_open(), which shared hosting often disables.
|
| Every task goes through TaskMonitor::run(), which records when it ran and
| how it ended; the panel shows this under Settings -> Background tasks.
| A new task must also be added to TaskMonitor::TASKS.
*/

Schedule::call(fn () => TaskMonitor::run('platform:heartbeat', function (): void {
    Cache::put(config('bots.scheduler.heartbeat_key'), now()->toIso8601String(), now()->addDay());
}))->everyMinute()->name('platform:heartbeat');

Schedule::call(fn () => TaskMonitor::run('bots:recover-stuck', function (): void {
    Artisan::call('bots:recover-stuck');
}))->everyMinute()->name('bots:recover-stuck')->withoutOverlapping(5);

/*
| There is no permanent queue worker: once a minute a worker drains the
| queue and exits before the next minute starts.
*/
Schedule::call(fn () => TaskMonitor::run('bots:queue', function (): void {
    Artisan::call('queue:work', [
        // Customer messages first, then the steps of the checks of test questions.
        '--queue' => 'default,'.config('bots.eval.queue'),
        '--stop-when-empty' => true,
        '--max-time' => (int) config('bots.queue.worker_max_time'),
        '--tries' => 1,
    ]);
}))->everyMinute()->name('bots:queue')->withoutOverlapping(5);

/*
| Voice messages nobody is waiting on (group talk kept as context) become text
| here, and failed transcriptions are tried again.
*/
Schedule::call(fn () => TaskMonitor::run('voice:transcribe', function (): void {
    app(VoiceBacklog::class)->hearWaiting();
}))->everyMinute()->name('voice:transcribe')->withoutOverlapping(5);

/*
| The sorting agent: decides which ticket the new messages of client chats belong to.
*/
Schedule::call(fn () => TaskMonitor::run('crm:sort-tickets', function (): void {
    app(TicketSorter::class)->sortWaiting();
}))->everyMinute()->name('crm:sort-tickets')->withoutOverlapping(5);

Schedule::call(fn () => TaskMonitor::run('crm:ask-if-solved', function (): void {
    app(SolvedQuestion::class)->askWhereQuiet();
}))->everyFiveMinutes()->name('crm:ask-if-solved')->withoutOverlapping(5);

Schedule::call(fn () => TaskMonitor::run('crm:close-silent-tickets', function (): void {
    app(TicketTracker::class)->closeSilent();
}))->everyTenMinutes()->name('crm:close-silent-tickets')->withoutOverlapping(5);

/*
| The AI's own solution of each new ticket, and its report once the ticket is closed.
*/
Schedule::call(fn () => TaskMonitor::run('crm:ticket-reports', function (): void {
    app(TicketReporter::class)->writeDue();
}))->everyMinute()->name('crm:ticket-reports')->withoutOverlapping(5);

/*
| Part C: a ticket solved outside the chat. The owner is asked in private Telegram how it was solved,
| reminded in working hours, and the report is written from the answer.
*/
Schedule::call(fn () => TaskMonitor::run('crm:staff-reports', function (): void {
    app(StaffReports::class)->run();
}))->everyMinute()->name('crm:staff-reports')->withoutOverlapping(5);

/*
| The accounting group: requests to the accountant become tasks, and open tasks are repeated
| to the group in the accountant's working hours.
*/
Schedule::call(fn () => TaskMonitor::run('crm:find-tasks', function (): void {
    app(TaskFinder::class)->findWaiting();
}))->everyMinute()->name('crm:find-tasks')->withoutOverlapping(5);

Schedule::call(fn () => TaskMonitor::run('crm:remind-tasks', function (): void {
    app(TaskBoard::class)->remindDue();
}))->everyMinute()->name('crm:remind-tasks')->withoutOverlapping(5);

/*
| The evening note about each employee: nothing happens before the hour in bots.employees.note_time;
| from then on the notes that are due are written, a few per minute.
*/
Schedule::call(fn () => TaskMonitor::run('crm:employee-notes', function (): void {
    app(EmployeeNotes::class)->writeDue();
}))->everyMinute()->name('crm:employee-notes')->withoutOverlapping(5);

Schedule::call(fn () => TaskMonitor::run('bots:eval-recover', function (): void {
    app(EvalRunner::class)->recoverStalled();
}))->everyMinute()->name('bots:eval-recover')->withoutOverlapping(5);
