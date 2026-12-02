<?php

use App\Tools\Builtin\CreateLead;
use App\Tools\Builtin\HandoffToHuman;
use App\Tools\Builtin\SearchKnowledge;
use App\Tools\Builtin\SendFile;

/*
|--------------------------------------------------------------------------
| AI Bot Platform
|--------------------------------------------------------------------------
|
| Models, limits and timeouts of the platform. Nothing here is specific to
| one bot or one business: per-bot values (model, enabled tools, history
| size) live in the `bots` table and fall back to the defaults below.
|
| Timing invariant (seconds), keep it true when changing numbers:
|   llm.timeout  <  agent.total_budget  <  queue.worker_max_time
|   agent.total_budget  <  agent.lock_seconds  <  recovery.stuck_after
|
*/

return [

    'timezone' => env('BOTS_TIMEZONE', 'Asia/Tashkent'),

    'llm' => [
        'default_driver' => env('BOTS_LLM_DRIVER', 'claude'),

        'claude' => [
            'api_key' => env('ANTHROPIC_API_KEY'),
            'base_url' => env('ANTHROPIC_BASE_URL', 'https://api.anthropic.com'),
            'version' => '2023-06-01',

            'default_model' => env('BOTS_DEFAULT_MODEL', 'claude-haiku-5-5'),
            'eval_model' => env('BOTS_EVAL_MODEL', 'claude-haiku-5-5'),

            'max_tokens' => (int) env('BOTS_MAX_TOKENS', 1024),
            'effort' => env('BOTS_EFFORT', 'low'),

            'timeout' => (int) env('BOTS_LLM_TIMEOUT', 25),
            'connect_timeout' => (int) env('BOTS_LLM_CONNECT_TIMEOUT', 5),

            'retry' => [
                'statuses' => [429, 529],
                'times' => 1,
                'delay_ms' => 2000,
            ],

            'prompt_caching' => (bool) env('BOTS_PROMPT_CACHING', true),

            /*
            | When a safety classifier declines a request, the API re-runs it
            | on a fallback model inside the same call. Only the listed models
            | accept the parameter; leave the list empty to switch it off.
            */
            'refusal_fallback' => [
                'beta' => 'server-side-fallback-2026-07-01',
                'models' => array_values(array_filter(explode(',', (string) env(
                    'BOTS_REFUSAL_FALLBACK_MODELS',
                    'claude-opus-5-5,claude-sonnet-5-5,claude-fable-5-2',
                )))),
            ],
        ],
    ],

    'agent' => [
        'max_steps' => (int) env('BOTS_AGENT_MAX_STEPS', 4),
        'total_budget' => (int) env('BOTS_AGENT_TOTAL_BUDGET', 45),
        'min_step_seconds' => (int) env('BOTS_AGENT_MIN_STEP_SECONDS', 5),
        'lock_seconds' => (int) env('BOTS_AGENT_LOCK_SECONDS', 60),
        'busy_message' => env('BOTS_BUSY_MESSAGE', 'Отвечу чуть позже.'),
        'refusal_message' => env('BOTS_REFUSAL_MESSAGE', 'Извините, с этим вопросом я помочь не могу.'),
        'platform_rules_path' => resource_path('prompts/platform_rules.md'),
    ],

    'memory' => [
        'max_history' => (int) env('BOTS_MAX_HISTORY', 20),
        // How many messages must slide out of the history window before they are folded into the summary.
        'summarize_batch' => (int) env('BOTS_SUMMARIZE_BATCH', 10),
    ],

    'queue' => [
        'worker_max_time' => (int) env('BOTS_WORKER_MAX_TIME', 50),
        'tries' => (int) env('BOTS_JOB_TRIES', 2),
    ],

    'recovery' => [
        'stuck_after' => (int) env('BOTS_STUCK_AFTER', 90),
        'give_up_after' => (int) env('BOTS_GIVE_UP_AFTER', 900),
    ],

    'telegram' => [
        'base_url' => env('TELEGRAM_BASE_URL', 'https://api.telegram.org'),
        'timeout' => (int) env('TELEGRAM_TIMEOUT', 10),
        'connect_timeout' => (int) env('TELEGRAM_CONNECT_TIMEOUT', 5),

        /*
        | The bot of this install. `php artisan db:seed` creates it from the token
        | (Database\Seeders\BotSeeder). In the database the token is stored encrypted.
        */
        'default_bot' => [
            'token' => env('TELEGRAM_BOT_TOKEN'),
            'name' => env('TELEGRAM_BOT_NAME', 'RSG Support'),
            'workspace' => env('TELEGRAM_BOT_WORKSPACE', 'RSG'),
        ],

        /*
        | Platform default for when a bot answers in a group chat. Each bot can
        | override it in its own settings (bots.group_reply_mode):
        |   mention_or_reply - only when mentioned or replied to (default)
        |   always           - every message
        */
        'group_reply_mode' => env('TELEGRAM_GROUP_REPLY_MODE', 'mention_or_reply'),
    ],

    'knowledge' => [
        // Sizes are in characters.
        'chunk_size' => (int) env('BOTS_CHUNK_SIZE', 1200),
        'chunk_overlap' => (int) env('BOTS_CHUNK_OVERLAP', 150),
        'search_limit' => (int) env('BOTS_SEARCH_LIMIT', 5),
    ],

    'tools' => [
        // Every tool the platform knows. A bot uses only those listed in its own enabled_tools.
        'builtin' => [
            SearchKnowledge::class,
            CreateLead::class,
            HandoffToHuman::class,
            SendFile::class,
        ],

        // The same phone in the same conversation within this time is one request, not two.
        'lead_dedupe_minutes' => (int) env('BOTS_LEAD_DEDUPE_MINUTES', 10),

        // Labels of the message the operators' chat receives on a handoff.
        'handoff_labels' => [
            'title' => env('BOTS_HANDOFF_TITLE', 'Нужен оператор'),
            'chat' => 'Чат',
            'reason' => 'Причина',
            'phone' => 'Телефон',
            'summary' => 'Кратко',
        ],
    ],

    'teaching' => [
        // Examples of good answers a prompt may carry. Every example is sent with every message.
        'max_examples' => (int) env('BOTS_MAX_EXAMPLES', 8),
    ],

    'eval' => [
        // The checker model that judges the answers to the test questions.
        // Start cheap; move up a model if it agrees with the teacher in fewer than agreement_min percent of verdicts.
        'judge_model' => env('BOTS_JUDGE_MODEL', 'claude-haiku-5-5'),
        'agreement_sample' => 20,
        'agreement_min' => 90,

        // Seconds for one answer of the bot and for one verdict of the checker.
        'answer_budget' => (int) env('BOTS_EVAL_ANSWER_BUDGET', 30),
        'judge_timeout' => (int) env('BOTS_EVAL_JUDGE_TIMEOUT', 20),

        // A check runs in steps of this length; the scheduler serves them after customer messages.
        'step_seconds' => (int) env('BOTS_EVAL_STEP_SECONDS', 20),
        'queue' => 'eval',

        // A run with no progress for stalled_after seconds is queued again; after give_up_after it is stopped.
        'stalled_after' => (int) env('BOTS_EVAL_STALLED_AFTER', 180),
        'give_up_after' => (int) env('BOTS_EVAL_GIVE_UP_AFTER', 1800),
    ],

    'vision' => [
        'enabled' => (bool) env('BOTS_VISION_ENABLED', true),
        // A photo is sent to the model base64-encoded, which adds a third to its size.
        'max_bytes' => (int) env('BOTS_VISION_MAX_BYTES', 3_500_000),
        // Photos shown to the model in one answer.
        'max_images' => (int) env('BOTS_VISION_MAX_IMAGES', 3),
        // The model that reads clients' pictures (AnyDesk ID, what is on the picture) and seconds for one reading.
        'reader_model' => env('BOTS_IMAGE_READER_MODEL', 'claude-haiku-5-5'),
        // On: every picture of every real chat is read and described, as voice messages are turned into text.
        // Off: only the pictures of clients switched on for it in their form. Each picture is one paid call.
        'read_all' => (bool) env('BOTS_READ_ALL_IMAGES', true),
        'reader_timeout' => (int) env('BOTS_IMAGE_READER_TIMEOUT', 20),
    ],

    /*
    | Developer machine only: open /panel as this person without the login form.
    | Ignored unless APP_ENV is "local" (see App\Http\Middleware\DevAutoLogin).
    */
    'admin' => [
        'auto_login' => env('ADMIN_AUTO_LOGIN'),

        // Telegram chat of the administrator: trouble the system cannot solve itself is sent there
        // (a recording that was not turned into text). Empty: the operators' chat of the bot.
        'telegram_chat_id' => env('ADMIN_TELEGRAM_CHAT_ID'),

        // The first admin, created by `php artisan db:seed` (Database\Seeders\AdminSeeder).
        'default' => [
            'email' => env('ADMIN_EMAIL'),
            'password' => env('ADMIN_PASSWORD'),
            'name' => env('ADMIN_NAME', 'Admin'),
        ],

        // Languages of the panel, in the order of the menu. The default one is APP_LOCALE.
        'locales' => ['uz' => "O'zbekcha", 'en' => 'English', 'ru' => 'Русский'],
    ],

    /*
    | Tickets: one issue of a client inside a chat.
    */
    // Our working days and hours, in the timezone above. A ticket is counted from a working hour,
    // and answer times are measured in working time. Days: 1 is Monday, 7 is Sunday.
    'work' => [
        'days' => array_map('intval', array_filter(explode(',', (string) env('BOTS_WORK_DAYS', '1,2,3,4,5,6')))),
        'from' => env('BOTS_WORK_FROM', '09:00'),
        'to' => env('BOTS_WORK_TO', '18:00'),
    ],

    'learning' => [
        // In learning mode a client is told "a specialist will answer" at most once in this many minutes. 0: never.
        'notice_minutes' => (int) env('BOTS_LEARNING_NOTICE_MINUTES', 60),
    ],

    'privacy' => [
        // Phone numbers and tax numbers (INN, PINFL) are replaced by placeholders in everything sent to the model
        // and put back in its answers and tool calls. Names are sent as they are.
        'mask' => (bool) env('BOTS_MASK_PERSONAL_DATA', true),
    ],

    'positions' => [
        // The model that proposes the description of a position when a person asks for it.
        'model' => env('BOTS_POSITION_MODEL', 'claude-haiku-5-5'),
        'timeout' => (int) env('BOTS_POSITION_TIMEOUT', 25),
        'max_tokens' => (int) env('BOTS_POSITION_MAX_TOKENS', 1500),
    ],

    'employees' => [
        // Every evening the model writes a working note about each of our employees from their conversations.
        'notes' => (bool) env('BOTS_EMPLOYEE_NOTES', true),
        // From this time of day (timezone above) the notes of the day are written.
        'note_time' => env('BOTS_EMPLOYEE_NOTE_TIME', '20:00'),
        'note_model' => env('BOTS_EMPLOYEE_NOTE_MODEL', 'claude-haiku-5-5'),
        // uz, ru or en: the language the note is written in.
        'note_language' => env('BOTS_EMPLOYEE_NOTE_LANGUAGE', env('APP_LOCALE', 'uz')),
        'note_timeout' => (int) env('BOTS_EMPLOYEE_NOTE_TIMEOUT', 25),
        'note_max_tokens' => (int) env('BOTS_EMPLOYEE_NOTE_MAX_TOKENS', 2000),
        // Seconds one run of the scheduler may spend on notes; the rest are written in the next minutes.
        'note_seconds' => (int) env('BOTS_EMPLOYEE_NOTE_SECONDS', 40),
        // How many times in one evening the model is asked about the same person after a failure.
        'note_tries' => 3,
        // The first note reads this many days back; later ones read from where the last one stopped.
        'note_first_days' => 7,
        // Limits of one reading: the employee's own messages, characters in all, and how far before
        // their first message a chat is read (in message ids).
        'note_messages' => 150,
        'note_characters' => 60000,
        'note_context_ids' => 30,
    ],

    'cases' => [
        // An open ticket with no new message for this many hours is closed by the scheduler.
        'silence_hours' => (int) env('BOTS_CASE_SILENCE_HOURS', 24),
        'topic_length' => 120,
        // Minutes of quiet after an answer before the bot asks the client "is it solved?". 0 switches the question off.
        'ask_solved_after_minutes' => (int) env('BOTS_CASE_ASK_SOLVED_MINUTES', 30),
        // The model that proposes a title and a description when a person starts a ticket by hand.
        'draft_model' => env('BOTS_TICKET_MODEL', 'claude-haiku-5-5'),
        'draft_timeout' => (int) env('BOTS_TICKET_DRAFT_TIMEOUT', 20),
        // "Start ticket" on a message takes it and at most this many messages after it.
        'draft_max_messages' => 30,

        // The sorting agent: once a minute the model decides which ticket each new message of a client chat belongs to.
        // Off: the simple rule (one open ticket per chat, no model call, no cost).
        'auto_sort' => (bool) env('BOTS_TICKET_AUTO_SORT', true),
        // Seconds one run of the agent may take.
        'sort_seconds' => (int) env('BOTS_TICKET_SORT_SECONDS', 40),
        // A chat is sorted when its newest message is at least this old, so a burst of short messages is one call.
        // Owner, 2026-12-01: five minutes after the client's message the bot clarifies or makes the ticket.
        'sort_quiet_seconds' => (int) env('BOTS_TICKET_SORT_QUIET_SECONDS', 300),
        // A request that is not clear yet: the bot greets, says it is the RSG bot, and asks the client one short question.
        // Never when one of our employees already wrote; at most clarify_max questions, then the ticket is made with what is known.
        'clarify' => (bool) env('BOTS_TICKET_CLARIFY', true),
        'clarify_max' => 3,
        // The bot introduces itself again only when it wrote nothing in the chat for this many hours.
        'intro_hours' => 12,
        // A voice, video or picture still being turned into text holds the sorting, at most this long.
        'media_wait_minutes' => 10,
        // A ticket the bot closed on the client's thanks can be opened again with "Not solved" for this many days.
        'reopen_days' => 3,
        // When the model keeps failing, messages waiting longer than this are filed by the simple rule.
        'sort_fallback_minutes' => (int) env('BOTS_TICKET_SORT_FALLBACK_MINUTES', 10),
        // Older messages without a ticket are left as they are.
        'sort_max_age_hours' => 24,
    ],

    // The AI's own solution of each ticket (written when it opens) and its report (written when it closes):
    // what was done, whether the AI's solution matched, what knowledge was missing. App\Crm\TicketReporter.
    'reports' => [
        'enabled' => (bool) env('BOTS_TICKET_REPORTS', true),
        'model' => env('BOTS_TICKET_REPORT_MODEL', 'claude-haiku-5-5'),
        'timeout' => (int) env('BOTS_TICKET_REPORT_TIMEOUT', 25),
        'max_tokens' => 2048,
        // Seconds one run of the scheduler task may take.
        'run_seconds' => 40,
        // Only tickets opened in the last hours get a solution: switching the reports on does not reach back into old tickets.
        'max_age_hours' => 48,
        // Knowledge passages given to the model with the ticket.
        'knowledge_hits' => 5,
        'tries' => 3,
        // Owner, 2026-12-01: for the first month only an admin sees the AI's solution and report, so operators
        // do not copy it and the report shows honestly whether the AI was right on its own.
        'show_to_operators' => (bool) env('BOTS_TICKET_REPORTS_TO_OPERATORS', false),

        // Part C (owner, 2026-12-01): a ticket whose chat does not show how it was solved (a call, AnyDesk,
        // a visit). The bot asks the ticket's owner in private Telegram, reminds, and writes the report from
        // the answer; when the employee has never opened the bot, the admin is asked to connect them.
        // App\Crm\StaffReports. Questions and reminders go only in working hours (bots.work).
        'staff' => [
            'enabled' => (bool) env('BOTS_STAFF_REPORTS', true),
            // The employee may write in several messages: the report waits this long after the last one.
            'quiet_seconds' => (int) env('BOTS_STAFF_REPORT_QUIET_SECONDS', 120),
            // A recording or a picture is waited for at most this long before the report is written without it.
            'media_wait_minutes' => 10,
            'remind_minutes' => (int) env('BOTS_STAFF_REPORT_REMIND_MINUTES', 120),
            // After this many reminders with no answer the bot stops asking (status no_answer).
            'reminders' => 3,
            // When the answer is too thin, the bot may ask this many more questions.
            'follow_ups' => 1,
            // The admin is asked to connect the same employee at most once in this many hours.
            'connect_notice_hours' => 24,
            // Only tickets closed in the last days are asked about.
            'max_age_days' => 7,
        ],
    ],

    'voice' => [
        // Platform default for turning voice messages into text. A bot and a single chat can override it.
        'listen' => (bool) env('BOTS_VOICE_LISTEN', false),
        // A language code (uz, ru, ...) or "auto".
        'language' => env('BOTS_VOICE_LANGUAGE', 'auto'),
        // Shorter, longer or larger recordings are not sent for transcription. The seconds are the defaults:
        // an admin sets his own for voice and for video in Settings (App\Speech\VoiceLimits),
        // never above ceiling_seconds.
        'min_seconds' => (int) env('BOTS_VOICE_MIN_SECONDS', 0),
        'max_seconds' => (int) env('BOTS_VOICE_MAX_SECONDS', 120),
        'ceiling_seconds' => 600,
        'max_bytes' => (int) env('BOTS_VOICE_MAX_BYTES', 20 * 1024 * 1024),
        // Seconds for one transcription. It is spent out of agent.total_budget, before the model is asked.
        'timeout' => (int) env('BOTS_VOICE_TIMEOUT', 15),
        'connect_timeout' => (int) env('BOTS_VOICE_CONNECT_TIMEOUT', 5),

        // In our own groups (operators, management, internal, teaching) the text of a voice or video message
        // is written into the chat as a reply to it. Never in a chat with a client.
        'show_in_our_chats' => (bool) env('BOTS_VOICE_SHOW_IN_OUR_CHATS', true),
        'show_characters' => 3500,

        // The scheduled task: once a minute it hears recordings nobody is waiting on and retries failed ones.
        'cron' => (bool) env('BOTS_VOICE_CRON', true),
        // Seconds one run of the task may take; the same cron minute also serves the queue.
        'cron_seconds' => (int) env('BOTS_VOICE_CRON_SECONDS', 20),
        // Older recordings are left as they are.
        'cron_max_age_hours' => 24,
        // How many times one recording is sent when the service does not answer.
        'tries' => (int) env('BOTS_VOICE_TRIES', 3),

        'neuronai' => [
            'api_key' => env('NEURONAI_API_KEY'),
            'base_url' => env('NEURONAI_BASE_URL', 'https://my.neuronai.uz/api/v1'),
        ],
    ],

    /*
    | Tasks for the accountant, found by the model in the accounting group (App\Crm\TaskFinder, TaskBoard).
    */
    'tasks' => [
        // Off: the group is not read and no task is made by itself.
        'auto' => (bool) env('BOTS_TASKS_AUTO', true),
        'model' => env('BOTS_TASK_MODEL', 'claude-haiku-5-5'),
        'timeout' => (int) env('BOTS_TASK_TIMEOUT', 20),
        // Seconds one run of the scheduled task may take.
        'find_seconds' => (int) env('BOTS_TASK_FIND_SECONDS', 25),
        // The group must be quiet this long before its new messages are read.
        'quiet_seconds' => 30,
        'max_messages' => 30,
        'max_age_hours' => 24,
        // When the model keeps failing, messages older than this are let go.
        'give_up_minutes' => 15,

        // While tasks are open, the list of them is repeated in the group this often. 0: never.
        'remind_minutes' => (int) env('BOTS_TASK_REMIND_MINUTES', 30),
        // The accountant's working days and hours, in the timezone above. Days: 1 is Monday, 7 is Sunday.
        'days' => array_map('intval', array_filter(explode(',', (string) env('BOTS_TASK_DAYS', '1,2,3,4,5')))),
        'from' => env('BOTS_TASK_FROM', '09:00'),
        'to' => env('BOTS_TASK_TO', '17:00'),
    ],

    'scheduler' => [
        'heartbeat_key' => 'platform:scheduler:last_run',
    ],

];
