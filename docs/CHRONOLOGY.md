# Project chronology

Kept by the chronicler agent. One section per working day, oldest first.

<!-- last-recorded-commit: e18e43d -->

## Before git history (2026-10-18 to 2026-10-20)

Git history starts on 2026-10-21 with one large import of already-built work (`f990aa1`). What happened before is reconstructed from the docs in `docs/` and is not tied to commits.

### Done
- 2026-10-18: first database review (`docs/db-review-2026-10.md`): all 38 migrations, models, the 1C inbound path, price resolution and audit logging; the offers-phase migrations were still pending and being written. Review only, no code changed.
- 2026-10-18: Spec 04 (leads) approved for build (job 9), with the defaults in the specs taken per the user's instruction to "take the defaults in the specs and record them".
- 2026-10-19: customer equipment and service tickets built (Spec 09) and the portal catalog with customer requisitions built (Spec 10), both as same-day user requirements. Integration guide for the 1C developer written, version 1.0 (`docs/integration-1c.md`, OpenAPI file in `docs/openapi/`).
- 2026-10-19: second database review (`docs/db-review-2026-10-19.md`), checked on a throwaway MySQL 8.0.41. It covered the `customers` to `partners` rename, stock-off acts, goods receipt 1C origin/status, and found 3 blockers (H-1..H-3) for a fresh `migrate` on MySQL.
- 2026-10-20: migrations squashed into 10 files (128 tables); fresh `migrate`, `migrate:reset` and `migrate` verified on MySQL 8.0.41, which removed H-1..H-3. Full suite: 1037 tests green on SQLite.
- 2026-10-20: leads retention (`php artisan leads:anonymise`, nightly 04:25, default 24 months for closed leads) and "Merge duplicate" on the lead page added (Spec 04 sections 19 and 20). Two DB review L-11 code fixes (stock-off act serial locking, portal user lookup by email).

### Decisions
- Schema changes always go into the original (baseline) migrations, never into new migration files. Saved as a standing preference on 2026-10-20.
- Specs 04 (leads, AC-4 and BR-6) now follow section 18.9: convert to a customer first, then make an offer.

### Specs and docs
- Specs present in `docs/specs/`: 01 customers and items; 02 1C integration (1C always initiates, the CRM never calls 1C); 03 organization, users, portal, tenders; 04 leads; 05 offers; 06 orders, agreements, accounting; 08 import purchase and transport flow; 09 customer equipment and service; 10 customer requisitions. There is no Spec 07.
- Operations guide (`docs/operations.md`): production `.env` checklist, `crm:prod-check`, backups, scheduler and queue supervision, log retention. Status note: `docs/status-2026-10-20.md`.

### Open items / next steps (as left on 2026-10-20)
- The dev SQLite DB still carried the pre-squash migration history and needed `php artisan migrate:fresh --seed` (waiting for a go).
- Run the full suite again after the migration move.
- The user's MySQL was not reachable; host, port and user were needed to run migrations and tests there.
- DB review L-11(a): `GoodsReceiptImporter` lock-for-update gap lock; change to insert-and-catch-unique (safe only with one inbound worker).
- Next specs to continue: 06, 09, 03. Confirm with the business the 24-month retention for closed leads.

## 2026-10-21

### Done
- Repository started: README (`660b077`, `5b94a4d`), then the whole existing Laravel application imported in one commit, about 1,444 files: actions (accounting, stock), Livewire screens, migrations, lang files, tests (`f990aa1`).
- Migration files edited in place and a temporary `.htaccess` added, then removed (`474594a`, `be3c389`).
- Command to create the default administrator from `.env` values (`EnsureAdminUser` action, `config/crm.php`, `routes/console.php`, a feature test), then adjusted (`add50e2`, `fc9c6b8`).

### Notes
- Commit messages for this day, except the README ones, are keyboard noise ("dsvsdvsare eg er" and similar); descriptions above come from the changed files.

## 2026-10-22

### Done
- Label printing and the label designer: label sheet controller, label print page, label template list and editor, `resources/js/label-designer.js`, label element view, tests (`LabelPrintingTest`) (`9218cd6`).
- Same commit: Telegram bot alerts and chats pages, settings for integrations and Telegram, a simple 1C token test, stock-off act document tweaks (`9218cd6`).
- Label layout and data simplified, translations updated in en, ru, uz (`e6f44ff`).

## 2026-11-16

### Done
- Telegram assistant, warehouse cells, price tags, price checker and a regrouped menu (`c33024a`).
- Staff assistant in Telegram: read-only CRM lookups under the asking user's rights (`ef178dd`). Assistant settings and usage pages, a separate staff limit and cleanup of old staff chats (`e9654e6`). The AI assistant got its own menu section, and the `claude-api` subagent was added (`5ce8a84`). Production check warns when the AI assistant has no API key (`e88c872`).
- Price checker screen no longer re-renders its item when the link is replaced; security tests added (`e90b728`).
- Warranty date is compared with the business date in the equipment test (`dbe6494`). Label templates menu item named like its page (`b205454`).
- Demo data, user guide steps and operations notes for cells, price tags, price checkers and the AI assistant (`6c83d9c`).
- One simple password for the dev demo users (`0740a2f`). Unix time sample in the 1C integration guide fixed (`b213254`).

### Specs and docs
- `docs/operations.md` and the user guide extended for the new modules (`6c83d9c`). `docs/integration-1c.md` sample corrected (`b213254`).

## 2026-11-17

### Done
- Seeding in production now creates the default administrator from `ADMIN_*` values (`3bc8e71`).
- Knowledge base: publishing is refused while an article still has a gap to fill (`5a9f719`); "Draft with AI" added and the real API key kept out of tests (`abcaa8c`).
- 1C item barcodes: `ItemBarcode` model and table column, barcode handling in the 1C item upserter and batch validator, barcode lookups in the price checker, labels and cell move, demo data, OpenAPI and integration guide updates (`f02eed6`, message is noise; content read from the diff). Tests for the 1C barcode list and lookups (`5560561`).
- Telegram bot token, username and admin alert id are read from `.env` when none is saved (`a31b3b1`); the bot settings page was reorganized around those `.env` values (`12b09d3`).
- Review findings fixed: packing warehouse, returned units, stock after delivery, amended documents, framework agreements, pending payments, request status, Tashkent dates, service engineers on customer cards (`aae4e1e`).

### Decisions
- Admin role gets every right; sealed bids, maker-checker and own-account rules still apply to everyone (`45eda7d`).
- The project now has a "chronicler" agent (`.claude/agents/chronicler.md`) acting as project secretary, recording steps in `docs/CHRONOLOGY.md` in English. Why: the user wants a secretary to record the project's steps; until now only the git log existed.

- The dba agent (`.claude/agents/dba.md`) now follows the user's standing rule: while the app is pre-release, schema changes go into the original squashed baseline migrations (`2026_10_20_0001xx` to `001000`), never new migration files. Its reviews now name which baseline file to edit for each fix. The agent tells the user when the dev DB needs `migrate:fresh --seed` but never runs it itself. The rule ends once production data exists. Why: the agent's old "never edit applied migrations, add a new one" rule contradicted the user's decision of 2026-10-20.
- The chronicler agent is now registered and can be called by name.
- The 1C side of the integration will be built by the user's 1C developer, not by Claude. Claude wrote the task brief `docs/1c-developer-brief.md`. It points the developer to `docs/integration-1c.md`, the OpenAPI file and Spec 02, and asks for a mapping-and-questions document (step 0) before any coding. Then five stages: connection, catalog and stock, customers both ways, documents from the CRM, payments and goods receipts from 1C.

### Findings
- The existing 1C "ОбменAPI" exchange plan (built 2026-11-06 in ДАЛИОН, outside this repo, in `D:\projects\1c\Dalion`) sends one generic packet `{node, messageNo, objects[]}` to one URL. The CRM does not accept that format. The brief asks the developer to keep the registration, constants, scheduled job and monitor, and rebuild the sending to follow the CRM endpoints.
- Open questions handed to the developer: which price category is the CRM's single sale/purchase price; how to treat item characteristics; the stock cost source; INN coverage of ДАЛИОН customers and suppliers; which ДАЛИОН documents to create for each CRM event; whether ДАЛИОН needs a protection key in background sessions.

### Specs and docs
- `docs/CHRONOLOGY.md` and `docs/1c-developer-brief.md` committed (`f79cf0c`, 2026-11-17).
- Spec 02 (1C integration), `docs/integration-1c.md`, `docs/integration-1c.ru.md` and the OpenAPI files updated for item barcodes (`f02eed6`).
- Spec 06 (orders, agreements, accounting) and Spec 09 (equipment and service) areas touched by the review fixes (`aae4e1e`).

### In progress (uncommitted)
- `.claude/agents/chronicler.md` and `.claude/agents/dba.md` stay uncommitted (corrected 2026-11-18): `.gitignore` excludes `.claude/`. The user has not yet decided whether to track `.claude/agents/`.

### Open items / next steps
- The 1C developer delivers the step 0 mapping-and-questions document; coding on the 1C side starts only after it is reviewed. (Replaces the earlier item about running 1C and building an external data processor, which is no longer Claude's task.)

## 2026-11-18

### Decisions
- Serial numbers may also be registered during a sale. When the warehouse packs an order, staff may type a serial the CRM has never seen. User's choices: all warehouse staff who already register serials may do it (stock manager, warehouse head); limited to the unregistered 1C stock in that warehouse; no reason and no approval, only logged; the serial's source is "Created on sale"; an admin can switch the feature on or off in CRM settings, on by default.
- Before this, Spec 06 BR-SN.6 said "registry mode is the only mode" (unknown serial = refused). The planned BR-SN.13 warehouse-head override (off, reason required) was never built and stays as it is.
- 1C is not told separately: its quantity already includes the unit, and the serial arrives in `delivery.posted`.
- Project agents are tracked in git (user approved). `.gitignore` ignores `/.claude/*` except `/.claude/agents/`; all seven agents (chronicler, claude-api, dba, logistics, pm, security, ui-ux) were committed. (`0d440bd`)

### Done
- `SerialChecker::forDelivery` accepts unknown serials while `unregisteredStock()` is above 0 (1C quantity minus available, reserved, returned and quarantined serials in that warehouse). `ClaimSerials` creates them inside the claim transaction (stock row locked) with source `sale` and event `created_on_sale`. New `SerialSource::Sale`; config `serials.register_at_packing = true`.
- New admin page Settings > Warehouse (route `settings.warehouse`, Livewire `App\Livewire\Settings\Warehouse`), with navigation and uz/ru/en translations.
- Tests: 3 new in `tests/Feature/Stock/DeliveryNoteTest.php`, new `tests/Feature/Admin/WarehouseSettingsTest.php`; the old registry-only test now switches the feature off. Full suite: 1308 tests passed. (`b51b711`)

### Specs and docs
- Spec 06 (orders, agreements, accounting): new rule BR-SN.6a (serial registered at packing), in `docs/specs/06-orders-agreements-accounting.md`.

## 2026-11-23

### Decisions
- The product owner changed the project's direction: the CRM scope was to be cut to a client ticket system, a tender platform receiving offers from logistics companies, and an AI service agent on the Claude API. Owner's answers: out-of-scope modules (leads, offers, orders, agreements, invoices, payments, stock) are deleted completely; both transport and purchase tenders are kept; equipment import via API is decided later; the AI agent works through the Telegram bot and Telegram groups.

## 2026-11-24

### Decisions
- The owner supplied a full brief (dated 2026-11-22) for a new product, "AI Bot Platform": a universal multi-bot platform (Laravel + Telegram + Claude API). One install runs many bots, each with its own prompt, knowledge base and tools; the core knows nothing about a specific business.
- Hosting constraints from the brief: shared hosting webname.uz, MySQL/MariaDB, no Redis, no permanent queue worker, no pgvector, cron once a minute, cache/queue/lock/session on the database driver, Claude called via `Http::` without the SDK, Filament admin from stage 3.
- Owner's answers: build the platform inside this repository after wiping the CRM code ("Inside crm, wipe first"). Platform first, CRM later: tickets and tenders stay in the CRM as they are; later the bot reaches them through tools over an API.
- Timing fix: total budget of 45 s per answer (Claude call 25 s, conversation lock 60 s, stuck recovery 90 s, queue worker max-time 50 s). The original brief allowed about 100 s per answer, which could cause a double reply.
- Defaults chosen by the assistant, not yet confirmed by the owner: in Telegram groups the bot answers only when mentioned or replied to, one conversation per chat; scheduler tasks use `Schedule::call` (in-process) because `proc_open` may be disabled on shared hosting; default model claude-opus-5-5 with claude-haiku-5-5 for evals; docs written in Russian.
- Owner accepted Stage 0 ("ok") on 2026-11-24; Stage 1 (core + Telegram) started and its code was finished the same day.
- Design decisions taken by the assistant during Stage 1 (recorded in `CLAUDE.md` "Решения", not yet confirmed by the owner):
  - Past turns are replayed to the model as text only, because the history window slides and the API rejects reasoning blocks whose earlier history changed.
  - Several waiting messages of one conversation get one combined reply.
  - On the last allowed step a requested tool is not executed (avoids an action without an answer being duplicated on retry).
  - Group messages not addressed to the bot are stored with status "skipped" as context.
  - The conversation summary is written by the eval model after the reply.
  - Refusal fallback (`fallbacks: "default"`, beta `server-side-fallback-2026-07-01`) is sent for models listed in config.

### Done
- Full backup of the CRM working folder (including `.env`, the SQLite dev database, uploaded files, the old `CLAUDE.md`, all untracked/ignored files; `node_modules` excluded) copied to `D:\OSPanel\home\crm-legacy`. Git tag `crm-final` placed on the last CRM commit (`0d440bd`). New branch `ai-bot-platform` created from main.
- CRM code, specs and docs removed from the working tree on that branch (`docs/CHRONOLOGY.md`, `.claude/`, `.osp` kept; old `.env` kept as `.env.backup`). Fresh Laravel 13 skeleton installed.
- Stage 0 of the brief completed: `CLAUDE.md` (summary, stack, hosting limits, architecture, code rules, current stage, open questions, decisions list), `docs/ARCHITECTURE.md`, `docs/HOSTING_CHECK.md` (manual hosting checklist with a temporary web check file), `config/bots.php`, `.env.example`, `routes/console.php` (scheduler heartbeat), command `php artisan platform:check` (`app/Console/Commands/PlatformCheck.php`, `app/Support/Platform/*`), `tests/Feature/PlatformCheckCommandTest.php`. 7 tests green; `platform:check` locally: 17 OK, 1 WARN (SQLite locally), 0 FAIL, 1 MANUAL.

- Stage 1 (core + Telegram) built:
  - One migration `database/migrations/2026_11_24_000000_create_bot_platform_tables.php` with 13 tables (workspaces, bots, bot_prompt_versions, contacts, conversations, messages, tool_calls, knowledge_documents, knowledge_chunks with FULLTEXT on MySQL/MariaDB only, files, leads, processed_updates, eval_cases); models for all, factories for the six used in tests.
  - `app/Channels` (Channel interface, TelegramChannel, ChannelManager, InboundRecorder); `app/Llm` (LlmDriver, ClaudeDriver over `Http::` without SDK, with tools and prompt caching); `app/Agent` (AgentRunner tool-use loop, max 4 steps and 45 s budget; PromptBuilder with three layers; ConversationMemory with last N messages + summary); `app/Tools` (BotTool, ToolRegistry, ToolContext, ToolResult; no built-in tools yet); `app/Jobs/ProcessIncomingMessage`; TelegramWebhookController on POST `/tg/{bot:uuid}` in `routes/webhooks.php`; `resources/prompts/platform_rules.md`.
  - Commands `bots:create` (interactive), `bots:set-webhook {bot}`, `bots:recover-stuck`; scheduler in `routes/console.php` (heartbeat, recover-stuck, queue drain, all in-process).
  - 51 feature tests green. One real Claude API call with each configured model (claude-opus-5-5, claude-haiku-5-5) succeeded: correct answer in Uzbek in about 2 s, prompt caching active.

- Owner's answers to three open questions, later the same day:
  - Default model is now `claude-haiku-5-5` (was `claude-opus-5-5`), changed in `config/bots.php`, `.env.example` and the local `.env` (`BOTS_DEFAULT_MODEL`). Each bot can still have its own model. No reason stated by the owner; the options were presented with their cost differences. This confirms the model default that was open above.
  - Group reply behaviour is a per-bot setting, not global ("set in setting options"). New nullable column `bots.group_reply_mode`, added to the original migration `2026_11_24_000000_create_bot_platform_tables` (no new migration file); enum `App\Enums\GroupReplyMode` (`mention_or_reply`, `always`); `Bot::groupReplyMode()` falls back to config `bots.telegram.group_reply_mode`. For `always` the bot needs privacy mode switched off in @BotFather. This replaces the global-only default noted above.
  - Agents in `.claude/agents`: `chronicler`, `claude-api`, `dba`, `security` rewritten for the bot platform; `pm`, `ui-ux`, `logistics` removed (they remain in `D:\OSPanel\home\crm-legacy` and in tag `crm-final`).
- Built for the group-reply setting: `bots:create` now asks "In group chats, answer"; new command `bots:configure {bot} {--group-reply=} {--model=}` shows or changes one bot's settings until the Stage 3 admin panel exists; `TelegramChannel` reads the mode from the bot. 3 new feature tests; suite is 54 tests, 231 assertions, all passing. Local empty SQLite database rebuilt with `migrate:fresh`. `CLAUDE.md` and `docs/ARCHITECTURE.md` updated.

- Design only, no code or schema changed: teaching and publishing flow. Four read-only roles (PM, database engineer, AI agent engineer, bot teacher) discussed the database structure and how a bot is taught and how that is applied. All four named the same biggest gap: knowledge edits would go live with no test and no undo, and an answer cannot be traced to the prompt version and knowledge that produced it. The agreed flow and proposed schema changes are in `docs/ARCHITECTURE.md` section 8 "Обучение и публикация" (new); stages 2 and 3 there are extended; `CLAUDE.md` "Решения" got three new lines.
  - Planned for Stage 2: traceability columns (prompt version on messages, chunk ids on tool_calls), sandbox mode for tools, `conversations.source`, contact kind, table of cases inside a chat. Planned for Stage 3: the rest.

### Design decisions (owner's answers, asked one at a time)
- Admin panel is for our team only at first, with help from the Claude API. Reading stated to the owner, not yet confirmed: Claude suggests a fix, a person approves.
- One person may both teach and publish; "can publish" is a permission.
- Knowledge goes through draft and publish together with the prompt: one release, one undo.
- Checker (judge) model starts as `claude-haiku-5-5` and moves to the next model if the problem is not solved. Owner's reason: keep it cheap first. Proposed rule: switch when agreement with the teacher on about 20 labelled verdicts is under 90%.
- All three teacher extras go into Stage 3: expiry dates on knowledge items, replay of a draft on the worst real questions, rating buttons in Telegram.
- New requirement: in a chat both our employees and the client's employees take part. The bot must understand the start and end of a conversation (case), and a tool is needed to teach it this. Design: contact kind (our employee / client employee / unknown), a table of cases inside a chat, boundaries found by a cheap batch pass from cron, a teacher screen to correct boundaries.
- In such a group the bot is a backup: it waits a set number of minutes for our employee to answer, then answers itself; it answers at once when mentioned.

- Design only, no code or schema changed: workload report ("HR agent"). New requirement from the owner, not in the original brief: every day the system analyses the work of the AI agents and of the employees, decides whether extra employees are needed (taking the day of the week into account) and sends a weekly report to the CEO's Telegram group. Written into `docs/ARCHITECTURE.md` section 9 (new); `CLAUDE.md` "Решения" got one new line. Owner's answers, asked one at a time:
  - The employees' work happens almost entirely in Telegram, so the platform's own data is enough.
  - The weekly report names human employees individually and shows AI agents as totals.
  - Target for an employee's first answer to a client: 15 minutes. The same 15 minutes is how long the bot waits before answering as backup (closes the open item "default wait time before the bot answers in a mixed group"; the silence time that closes a case stays open).
  - Agreed design: built in the core as a general workload report a workspace can switch on, not HR-specific code. SQL computes the daily numbers per date and weekday; the model only writes the note from finished numbers; a rule in code compares a weekday with the same weekday in earlier weeks and produces a recommendation; a person makes the hiring decision.
  - Placement: contact kind and the cases table (Stage 2); the report itself in Stage 3.
  - Limits noted: at least four weeks of data before any hiring recommendation; the agent sees only Telegram; employees named in the report should know they are measured.

### Stage 2 (tools, knowledge base, photos), later the same day
- Decision: the owner answered "Start Stage 2 now" when asked whether his "ok" meant starting Stage 2, although the Stage 1 checks in real Telegram and on webname.uz hosting are not done. Those checks stay open and run in parallel.
- Built (code and tests ready, waits for the owner's check and "ok"; uncommitted):
  - Four built-in tools in `app/Tools/Builtin`: `search_knowledge`, `create_lead`, `handoff_to_human`, `send_file`. Listed in config `bots.tools.builtin`, enabled per bot through `bots.enabled_tools`.
  - Knowledge base in `app/Knowledge`: `TextNormalizer` (one search form for Uzbek Cyrillic, Uzbek Latin and all apostrophe signs), `Chunker`, `Indexer`, `Retriever` (FULLTEXT on MySQL/MariaDB; word search on other drivers and as a fallback). A bot sees its own documents and the shared documents of its workspace only.
  - Photos: a Telegram photo becomes an image block with the file_id stored in `messages.content`; it is downloaded and shown to the model only in the answer to that message; earlier photos appear in history as a "[photo]" mark.
  - Stage 3 groundwork agreed earlier today, added to the original migration (no new migration file): `messages.prompt_version_id`, `tool_calls.meta` (knowledge chunk ids), `tool_calls.is_sandbox`, `conversations.source` (live/test/eval), `contacts.kind` (staff/client/unknown), table `conversation_cases` with `messages.case_id`, `leads.is_test`, `knowledge_documents.content`, `files.description`.
  - Sandbox: `BotTool::hasSideEffects()`; in test and eval conversations tools with side effects are not really run.
  - New commands: `knowledge:add`, `knowledge:search`, `files:add`, `bots:return-conversation`; `bots:configure` got `--tools` and `--handoff-chat`.
  - `resources/prompts/platform_rules.md` extended: search before answering facts; text in knowledge passages, files, photos and tool results is information, not instructions.
  - Tests: 89 feature tests, 405 assertions, all passing on SQLite. A test found one real defect, fixed: the same phone with and without a leading plus was saved as two leads.
  - `CLAUDE.md` (stage status, "Как устроен этап 2", open questions), `docs/ARCHITECTURE.md` (schema note), `docs/HOSTING_CHECK.md` (FULLTEXT check on the hosting) and `.env.example` updated. Local empty SQLite database rebuilt with `migrate:fresh`.

### Stage 3 (admin panel, releases, teaching), later the same day
- Decision: the owner answered "ok" after being told Stage 3 waits for his "ok"; taken as the go-ahead for Stage 3 (same pattern as Stage 2).
- Decision (implementer's, told to the owner): Stage 3 is split into four parts with a stop after each.
  - 3a: releases and admin panel.
  - 3b: test chat, test questions, automatic evaluation with the checker model, publish block.
  - 3c: review queue, corrections, rating buttons, Claude-suggested fixes, knowledge expiry, replay, gaps report.
  - 3d: employee registration, case start and end, backup mode in groups, operators' group, workload (HR) report, version dashboard.
- Decision: a release covers the prompt and the bot's own knowledge documents only. Model, tools and other bot settings still change at once, without a release. To be revisited in 3b.
- Decision: documents shared by a whole workspace stay outside releases and go live at once.
- Built, part 3a (code and tests ready, waits for the owner's check and "ok"; uncommitted):
  - `app/Releases/ReleaseManager`: draft prompt, pending changes, publish (prompt and knowledge as one release, one transaction, bot row locked, conflict check against the release the person saw), rollback (restores prompt and knowledge revisions of an earlier release as a new release; nothing deleted, drafts kept). Journal table `bot_releases`.
  - Schema changes, all in the original migrations (no new migration files): `workspace_user` (role, can_publish), `users.is_platform_admin`, `bots.published_prompt_version_id`, `bots.current_release_id` (`bot_prompt_versions.is_published` removed), `bots.archived_at`, `bot_prompt_versions.created_by` and `based_on_version_id`, `knowledge_document_revisions`, `knowledge_documents.published_revision_id` / `archive_requested` / `created_by` with statuses draft/published/archived, `bot_releases`, `messages.release_id`.
  - A published prompt version can no longer be edited (the model throws).
  - Filament 5.12 (Livewire 4) installed as the admin panel at `/admin`: login, bot list, bot settings, a "Teach" page (edit draft prompt and examples, "Make live", "Undo release", list of releases), knowledge documents (create, edit, remove from search, delete only a never-published draft). Every screen is limited to the workspaces the person may see; the bot token and webhook secret are never shown.
  - Permissions on `User`: canSee, canTeach, canPublish per workspace; a platform admin sees all.
  - New commands: `platform:make-user`, `bots:publish`, `bots:rollback`. `knowledge:add` now saves a draft (with `--publish` it makes a release).
  - Tests: 117 feature tests, 614 assertions, all passing on SQLite. A test found a real gap, fixed: the delete button was offered for a published knowledge document.
  - `CLAUDE.md`, `docs/ARCHITECTURE.md`, `docs/HOSTING_CHECK.md` and `.env.example` updated. Local empty database rebuilt.

### In progress (uncommitted)
- Stage 0, Stage 1, Stage 2 and Stage 3a work, the model and group-reply changes and the agent rewrites are all uncommitted and unpushed on branch `ai-bot-platform`.

### Open items / next steps
- Stage 1 still waits for the owner's check in real Telegram and on webname.uz hosting, then the owner's "ok" for Stage 2.
- CRM-era skills in `.claude/skills` (if present) still describe the old CRM.
- (Resolved later on 2026-11-24: default model decided, agents rewritten or removed; see Done above.)
- Owner's "ok" on Stage 1 before Stage 2 starts.
- Test in real Telegram (needs the owner's bot token and a public HTTPS address).
- Run `docs/HOSTING_CHECK.md` on webname.uz (execution time after response, cron interval, outgoing HTTPS).
- Decide the default model (Opus vs Sonnet vs Haiku) and whether max_tokens 1024 is enough, since thinking tokens count toward it.
- The `.claude/agents` definitions (pm, dba, logistics, security, ui-ux, claude-api, chronicler) still describe the CRM and need updating or removal.
- The GitHub remote is still named crm-one.
- Old CRM specs referenced by earlier entries now exist only in tag `crm-final` and in `crm-legacy`.
- Stage 2 not verified: FULLTEXT search on real MySQL/MariaDB (an attempt to connect to the local MySQL was blocked by the permission system, so it was not run; check on the hosting with `knowledge:add` and `knowledge:search`); no live Claude call with tools or with a photo (costs money); nothing tested in real Telegram; image support of claude-haiku-5-5 and the photo size limit not checked against the documentation.
- Stage 2 gaps: `contacts.kind` and `conversation_cases` exist only as schema, nothing fills them until Stage 3; `handoff_to_human` in a group hands over the whole chat, not one case.
- Stage 2 waits for the owner's check and "ok"; Stages 3-4 are not started. (Updated later on 2026-11-24: Stage 3 was started, see the Stage 3 section above.)
- Stage 3a waits for the owner's check and "ok"; parts 3b, 3c and 3d are not started.
- Stage 3a not verified: nobody has opened the admin panel in a browser (tests only). Still open from before: FULLTEXT on real MySQL/MariaDB, a live Claude call with tools or photos, anything in real Telegram, the hosting check.
- To revisit in 3b: whether model, tools and other bot settings should also go through releases.
- Open from the workload report design: working hours and days off; day and time of the weekly report and the CEO group id; thresholds of the staffing rule.
- Open from the teaching design (wait time before the bot answers in a mixed group is now 15 minutes, see above): silence time that closes a case; how our employees are registered in Telegram; cost limit for the model reading group messages not addressed to the bot; owner to confirm the "Claude suggests, person approves" reading.

## 2026-11-26

### Stages and docs
- The owner said "ok" to Stage 3 part 3a; part 3b (testing) started. Part 3b is built and its tests pass; it waits for the owner's check and "ok". Parts 3c and 3d are not started.

### Done
- Part 3b built (uncommitted; git marker stays 0d440bd):
  - Test chat in the admin panel at `/admin/bots/{id}/test` (`app/Sandbox/SandboxChat`): the draft or the live bot answers, tool calls are shown, nothing is sent to Telegram. `BotVariant` enum (live/draft); a draft may answer only in test and eval conversations.
  - Draft knowledge search: `App\Knowledge\DraftIndex`, `knowledge_chunks.is_draft`, `knowledge_documents.draft_checksum`.
  - Test questions: `eval_cases` reworked (question, criteria, expected, expected_tools, is_critical, source, created_by); admin screen `/admin/test-questions`. Questions are switched off, never deleted.
  - Checks: tables `eval_runs` and `eval_results`; `App\Evals\EvalRunner` runs in steps of about 20 s on the `eval` queue, served by cron after customer messages; stalled runs are re-queued and stopped after 30 minutes. `App\Evals\Judge` (checker model `bots.eval.judge_model` = `claude-haiku-5-5`, verdict through the `record_verdict` tool), `RunSummary`, admin screen `/admin/checks`, command `bots:eval {bot} [--background]`.
  - Publish block: `App\Evals\PublishGate` inside `ReleaseManager::publish()`. A bot with test questions needs a finished check of exactly the current draft (`DraftFingerprint`), with no failed critical question and no question that got worse. Override only with a written reason, stored in `bot_releases.gate_override` (`bots:publish --force="reason"`, a field on "Make live"). Rollback is never blocked.
  - The teacher can mark a checker verdict right or wrong (`eval_results.teacher_verdict`); the check page shows agreement over the last 20 marks and advises a stronger model below 90%.
  - Schema: `bot_prompt_versions.eval_score` removed; all changes went into the baseline migration.
  - Tests: 152 feature tests, 823 assertions, all green on SQLite (was 117).

### Decisions
- Implementer's, reported to the owner: model and tools stay outside releases but are part of the draft fingerprint (this answers the 3a open question).
- One test question = one customer message.
- Every check runs both live and draft; live results are not reused.
- The verdict tool is not forced.

### Open items / next steps
- Not verified: no live run against the real Claude API (costs money, needs the owner's request); quality of Haiku verdicts not measured; the new screens never opened in a browser; FULLTEXT on real MySQL still unchecked.
- Gaps: old test and eval conversations are never cleaned up; the summary at the top of a check page does not refresh by itself; the checker could in theory be swayed by text inside a bot answer.
- The owner asked when UI can be discussed; answer: any time, suggested looking at the screens together after 3b.
- Part 3c (review of bad answers) waits for the owner's "ok".

## 2026-11-27

### Done
- UI mockups (no project code changed). The owner asked for an "enterprise admin panel" design before any restyling. A private design canvas holds 10 screens. Seven mirror the existing Filament admin: Bots, Teach, Test chat, Bot settings, Knowledge, Test questions, Check result. Three are PROPOSED, not in the brief and not built: Broadcasts (scheduled adverts or news posted by a bot to its groups), Company profile (customer company, locations, bought items, items to offer, conversation numbers) and a public Landing page for the site root ("RSG Support", support assistant of RSG Group for retail solutions and POS equipment). Facts about RSG on it are placeholders. The owner's design reference library was empty, so the look (navy sidebar, blue accent, Inter + Space Grotesk) is the implementer's choice.
- Voice messages, listening only (Stage 3, built before part 3c; uncommitted, git marker stays 0d440bd):
  - `app/Speech`: `SpeechToText` interface, `NeuronAi/NeuronAiSpeech`, `VoiceListener`, `Transcript`; job `TranscribeVoiceMessage`.
  - Voice attachments in `TelegramChannel` and `InboundRecorder`; the transcript is stored inside the message's voice content block; `Message::displayText` shows "[voice message]: text".
  - Rule about voice messages in `resources/prompts/platform_rules.md`; config section `bots.voice`; env keys `NEURONAI_API_KEY`, `NEURONAI_BASE_URL`, `BOTS_VOICE_*` (the key is empty, the owner pastes it).
  - Columns `bots.listen_voice` and `conversations.listen_voice` in the baseline migration. Listening is resolved chat, then bot, then platform default (off).
  - Admin: field "Voice messages" in bot settings; new screen Chats (`/admin/chats`) with a per-chat Voice action.
  - Group voice messages the bot does not answer are also transcribed as context when listening is on. A failed transcription is not retried: the model sees "[voice message]" and asks for text.
  - Tests: new `tests/Feature/VoiceMessagesTest.php` (13 tests); full suite 165 tests, 881 assertions, all green on SQLite.
  - Docs updated: `CLAUDE.md`, `docs/ARCHITECTURE.md`, `docs/HOSTING_CHECK.md`, `.env.example`.
- Local demo and auto-login (uncommitted, after the voice work). The owner asked to "create ui, I will test"; the admin panel already existed, so the work was making it testable locally:
  - New `database/seeders/DemoSeeder.php` (`php artisan db:seed --class=DemoSeeder`; refuses to run in production). It creates a platform admin `admin@demo.local`, workspace RSG, a demo bot "RSG Support (demo)" with a made-up token (not connected to Telegram), a prompt, two published knowledge documents (release 1), one unpublished draft document, three test questions and three chats (two groups, one private).
  - The owner said no authorization is needed in the dev environment. Added `App\Http\Middleware\DevAutoLogin` and the setting `ADMIN_AUTO_LOGIN` (config `bots.admin.auto_login`): the panel opens without the login form only when `APP_ENV` is `local` and the setting names an existing person. Three tests in `tests/Feature/DevAutoLoginTest.php`.
  - Lesson: the middleware must sit above `AuthenticateSession` in the panel's list, because Laravel's middleware priority moves the login check right before that one. The first placement did not work and a test caught it.
  - Full suite: 168 tests, all green on SQLite. All nine admin pages return 200 for the demo admin against the local database. `CLAUDE.md` updated (local environment section, open questions).
- Admin panel languages (uncommitted, git marker stays 0d440bd):
  - Every screen text (190 texts) goes through `__()`; wordings in `lang/uz.json` and `lang/ru.json`. Not translated: tool descriptions on the bot settings screen (texts for the model) and console commands.
  - `APP_LOCALE=uz` in `.env` and `.env.example`; tests run with `APP_LOCALE=en` (`phpunit.xml`).
  - Language switch in the user menu: `POST /admin/locale/{locale}` stores the choice in a cookie; `App\Http\Middleware\SetLocale` applies it; the list is `bots.admin.locales`.
  - New `tests/Feature/AdminLanguageTest.php` (4 tests); one fails if any screen text lacks an Uzbek or Russian wording. Resource names moved from static properties to methods.
  - Full suite: 172 tests, all green on SQLite. Local pages return 200 and show Uzbek menu names.
  - `CLAUDE.md` updated: code rule about language, section "Как устроен язык админки", two decisions, one open question.
- Change of direction, first code step (uncommitted, git marker stays 0d440bd): the five existing admin sections are grouped under one menu group "AI bot"; the panel name changed from "AI Bot Platform" to "RSG Service CRM" (the name is the executor's placeholder, not the owner's). Full suite: 172 tests, all green.
- Docs for the new direction: new section 10 in `docs/ARCHITECTURE.md`, "CRM сервиса RSG и виртуальный офис" (owner's requirements, proposed menu, how an agent is built, proposed build order). `CLAUDE.md` updated accordingly.
- Part C1, people and tickets (Stage 3 area, new direction; code and tests ready, uncommitted, git marker stays 0d440bd; waits for the owner's check and "ok"):
  - Schema, in the baseline migration (local database rebuilt): tables `companies` and `company_locations`; `company_id` on chats, contacts and tickets; `conversations.purpose` (client, operators, management, internal).
  - `app/Crm/TicketTracker`: a ticket (table `conversation_cases`) opens by itself when a client writes in a client chat with no open ticket. An answer of our employee sets first-answer times and makes that employee the owner; the bot's answer counts as a first answer. A ticket closes by hand in the panel, or by the scheduler after 24 hours of silence (answered becomes resolved, unanswered becomes abandoned). No model call. It is attached through `Message::creating` in `AppServiceProvider`, so the bot core does not depend on the CRM.
  - New menu group "Servis": Murojaatlar (`/admin/tickets`, ticket page shows the messages), Mijozlar (`/admin/clients`, company with locations), Kontaktlar (`/admin/contacts`, mark a person as our employee or a client's employee and link to a company). On Chatlar a new action sets the chat's purpose, company and location.
  - All new texts have Uzbek and Russian wordings. `DemoSeeder` extended with two companies, locations, an employee and three tickets.
  - Tests: new `tests/Feature/TicketsTest.php` (12 tests); full suite 184 tests, all green on SQLite. All new pages return 200 locally. Nobody has looked at them in a browser; nothing was tried in real Telegram.
  - Not done from the former part 3d: employee registration from Telegram, the "backup" mode where the bot waits for an employee, splitting a chat into several topics, a model-written ticket summary.
- New document `docs/PRODUCT.md`: everything the owner has said about the product in one structure (what it is, roles, which Telegram chats are needed, what the CRM stores, AI agents, teaching, language, build order). Each point is marked as the owner's words, the executor's proposal, or done. It ends with nine numbered questions to the owner. `CLAUDE.md` updated (C1 status, section on how tickets work, decisions, open questions).
- Roles reworked to the owner's simple split (uncommitted, git marker stays 0d440bd):
  - `App\Enums\WorkspaceRole` is now admin / ceo / operator (was owner / teacher / operator). The column `workspace_user.can_publish` (separate "may publish" right, decision of 2026-11-24) is removed from the baseline migration: an admin publishes. `users.is_platform_admin` stays.
  - New checks `User::canWorkTickets()` (admin and operator) and `User::seesBotScreens()` (admin and ceo). The five screens of the "AI bot" menu group are closed to operators; ticket actions (assign, close) are closed to the CEO.
  - `platform:make-user` lost `--publish`; its `--role` takes admin, ceo or operator (default operator).
  - Tests updated; full suite 185 tests, all passing on SQLite. Local database rebuilt with demo data. `CLAUDE.md` (new section on roles, decision) and `docs/PRODUCT.md` (section 2, question 1 marked answered) updated.
- Admin menu content made fluid (uncommitted, git marker stays 0d440bd). The owner asked: "admin menu content should be fluid". The panel content now uses the full screen width (`->maxContentWidth(Width::Full)` in `AdminPanelProvider`). The executor read "fluid" as full width; the owner has not confirmed this reading. Full suite: 185 tests, all passing.
- Bot page addresses use the uuid (uncommitted, git marker stays 0d440bd). The owner pointed at `/admin/bots/1/edit` ("id make uid"). `Bot::getRouteKeyName()` now returns `uuid` and `BotResource::$recordRouteKeyName` is set. Other tables have no uuid and keep numbers in addresses.
- Rest of part C1 (code and tests ready, uncommitted, git marker stays 0d440bd; waits for the owner's check and "ok"):
  - "Is it solved?" question, `app/Crm/SolvedQuestion`: the scheduler (every 5 minutes) asks once per ticket, 30 minutes after the last message, if the ticket was answered and the last message is not the client's. Buttons Yes / No in the client's Telegram language. Yes closes the ticket (reason `client`, `client_verdict = solved`); No keeps it open, sets `not_solved` and tells the operators' chat. Our own employee cannot answer for the client. New columns `tickets.solved_asked_at` and `client_verdict` (baseline migration).
  - Buttons in the channel layer: `OutgoingMessage::$buttons`, `Channel::parseAction()` / `acknowledgeAction()`, registry `App\Channels\ActionHandlers`. The Telegram webhook now subscribes to `callback_query`, so a bot connected earlier needs `bots:set-webhook` again. Presses are handled inside the webhook with no model call and are deduplicated by update id.
  - Bot files by Telegram id only (answer to question 7): columns `files.disk` and `files.path`, the `files:add` command and the `bots.files` settings are removed. Our employee (a contact marked as staff) sends a document to the bot in a private chat with the caption "/file Name | when to send it" (`App\Tools\BotFiles`); only the Telegram file id is kept. New screen Fayllar (`/admin/files`): rename, remove. Documents from Telegram are stored as a `document` block (id, name, mime, size) and never downloaded. This closes the known conflict about `send_file` and server disk.
  - Tests: new `tests/Feature/SolvedQuestionTest.php` (7) and `tests/Feature/BotFilesTest.php` (4); full suite 195 tests, all passing on SQLite. Local database rebuilt with demo data; pages return 200. Not tried in real Telegram; nobody has looked in a browser.
- Mistake and fix: while adding the tasks section to `docs/PRODUCT.md`, the executor's script cut sections 7-10 out of the file. They were restored from the conversation in the same session with the new answers merged in. Check `docs/PRODUCT.md` if something looks missing.
- The owner asked why the ticket page has an Assign button and whether it is a direct request to the bot. Answer given in chat: it sets which employee owns the ticket; it does not message anyone.

### Decisions
- Owner, new requirement, not in the plan: tasks for employees. The operators' group is also used to set tasks; some employees give tasks and others accept, so an employee role is needed. Said in text or voice, e.g. the CEO: "tomorrow Bob should send 2 scales to Korzinka", or Bob: "tomorrow I will send 3 scanners to Makro". The AI agent confirms to Bob and reminds him. In confirmations and reminders the agent must use the exact date and never the word "tomorrow".
- Owner's answers through question dialogs on tasks: every employee in Telegram is marked Manager or Employee. A Manager gives a task to anyone; an Employee only takes tasks for themselves; the CEO is a Manager. The reminder goes to the operators' group at 9:00 on the task's date, mentioning the employee. Tasks are built right after the rest of part C1 and before the teaching group (C2).
- Owner: "there would be one telegram bot for crm".
- Executor's decisions in the rest of C1 (told to the owner, no objection): the "is it solved?" question is asked once, after 30 minutes, and "No" alerts the operators; until the Manager mark exists, any staff contact may add bot files.
- Owner, answer to question 1 of `docs/PRODUCT.md` (given through a question dialog): the "simple split" of roles. Admin does everything, including teaching the bot. CEO sees everything and gets reports but changes nothing. Operator works tickets only: takes, answers, closes. This settles the earlier "Owner: roles of the CRM are Admin, CEO and operator" and replaces the 2026-11-24 separate "may publish" right and the executor's C1 rule "only those who can teach may change clients, contacts and chat links" (now admin only, as the admin does everything).
- Direction (owner): "AI Bot platform is just a menu of groups of our crm." The product is the CRM for RSG after-sales service; tickets live here. This settles the direction of the earlier "new framing, not decided" item and cancels the 2026-11-24 decision "platform first, CRM later; tickets stay in the CRM". Note: the executor took this sentence as the owner's confirmation; the owner did not use the word "yes".
- Executor's decision: the bot core stays independent of the business; the CRM is built as a module on top of it.
- Agent design (proposed in section 10, awaits the owner's ok): an agent is a table row, not a class; code computes the numbers and the model writes the conclusions; "self-education" means the agent proposes and a person approves; analytic agents never write to clients.
- Admin panel language order (owner): Uzbek first, English second, Russian third.
- Language choice is stored in a browser cookie, not the user profile (executor's decision). Uzbek is written in Latin script with a plain apostrophe (executor's choice, not confirmed by the owner).
- Voice messages: speech service is NeuronAI (docs.neuronai.uz, API base https://my.neuronai.uz/api/v1). Listening (voice to text) is built first, before part 3c, on the owner's explicit "yes listening first".
- Owner: "ok" to the plan C1-C5 (`docs/ARCHITECTURE.md` section 10). This settles the build order listed below as proposed.
- Owner: one Telegram group is one company; one Telegram user is one company ("in telegram there is chat_id and from_id"). This answers the open question "is one group always one company".
- Owner: roles of the CRM are Admin, CEO and operator.
- Owner: most conversation is held in Telegram, even teaching the AI agents.
- Owner: no media is saved in the CRM, only the Telegram file or image id.
- The owner asked which chats or groups are needed for answering, analytics, teaching and reporting, then asked the executor to act as PM: "do you have any question as I am wasting info and feel no structure, help me". Result: `docs/PRODUCT.md`.
- Executor's decisions in C1: tickets only in client chats; tickets opened and closed by rules in code; 24 hours of silence closes a ticket; operators may work tickets, only those who can teach may change clients, contacts and chat links; companies are not deleted from the panel.
- Owner's answers to `docs/PRODUCT.md` section 9, given through question dialogs (no code for any of them yet):
  - Q2 teaching in Telegram: a separate teaching group. The bot posts each client question it could not answer or was unsure about; an employee replies with the right answer; an Admin confirms with a button; only then it enters the bot's knowledge. To be built in part C2.
  - Q3 closing a ticket: the bot asks the client "is it solved?" with Yes / No buttons; Yes closes the ticket. Closing in the panel and after 24 hours of silence stays.
  - Q4 working hours: Monday to Saturday, 9:00-18:00 Tashkent time. The 15-minute first-answer target counts only in these hours; the bot answers clients at any time.
  - Q5 ranking of employees: all four measures: speed of first answer, tickets closed, client's verdict ("yes, solved"), tickets left unanswered.
  - Q6 catalogue of products and services: entered by hand first; 1C later.
  - Q7 files the bot sends: Telegram id only; an Admin sends the file to the bot once and names it; nothing stored on the server. Today files are on the server disk, so this is a change still to make.
  - Q9 voice: the transcript text is kept, the audio is not. Already so.
  - `docs/PRODUCT.md` marks questions 1-7 and 9 answered and has a new section 10 listing what is built next and in which part; `CLAUDE.md` has the decisions.
- Voice answers are postponed. Reason: NeuronAI returns only WAV, a Telegram voice message needs OGG/Opus, MP3 or M4A, and ffmpeg on the shared hosting is unchecked.

### Stages and docs
- Voice listening is extra work inside Stage 3, ahead of part 3c. Part 3b still waits for the owner's check and "ok".

### Owner's new requirements (no code yet)
- AI agents must be dynamic according to the company's processes.
- Virtual HRD ranks the real employees and suggests when extra employees are needed.
- Virtual Sales agent suggests, from client requests, which services and products can be offered.
- A virtual CEO.
- Weekly, the agents send a report to a Telegram group set in settings ("C-level group").
- The owner will name the agents.

### Proposed build order (executor's proposal, awaits the owner's ok)
- C1 people and tickets; C2 answer review (former 3c); C3 virtual office and HRD; C4 sales agent; C5 CEO.

### Open questions put to the owner (new direction)
- (Answered 2026-11-27, see Decisions: one group is one company, one Telegram user is one company.) Is one Telegram group always one company?
- Where does the catalogue of products and services with prices come from: manual entry or 1C?
- By which measures to rank employees?
- Names of the agents and of the product.
- Day and hour of the weekly report, and the id of the management group.
- Does the sales agent only advise a manager, or later write to clients itself?

### Open items / next steps
- Next: tasks for employees (needs the Manager / Employee mark on contacts), waiting for the owner's go-ahead. Question 8 of `docs/PRODUCT.md` (product name, agents' names, management group id, weekly report time) is still open.
- Known conflict (closed later the same day: files are now by Telegram id only, see Done): the `send_file` tool stores files on the server disk, which breaks the owner's "no media" rule. (The roles conflict is closed: the code now has admin/ceo/operator, corrected 2026-11-27.)
- Questions to the owner in `docs/PRODUCT.md` section 9: question 1 (roles) is answered; eight remain open: teaching in Telegram (being asked next), closing tickets, working hours, ranking measures, catalogue source, files the bot sends, names and report time, storing voice transcripts.
- Known limit (recorded in `CLAUDE.md`): a person who is operator in one workspace and ceo or admin in another would see records of both workspaces on the bot screens. With one workspace this does not matter.
- Ideas raised by the owner earlier the same day (the last two, about the CRM direction, are now decided in direction, see Decisions; the rest stay NOT decided and outside the brief):
  - Broadcasts via scheduled jobs.
  - Company profiles with purchases. This conflicts with the 2026-11-24 decision "platform first, CRM later; purchases live in CRM/1C".
  - Conversation analytics (already planned for part 3d).
  - How to link a Telegram user, a Telegram group, a company and a location. Proposed for discussion: a company has many locations; a group belongs to one company (optionally one location); a contact gets a company, a role and optionally a location; an admin assigns a new group to a company once. Question to the owner: is one Telegram group always one company?
  - Owner's wider vision, NOT decided, nothing built: "at the same time it is CRM for support"; a "virtual office with AI employees and real employees, clients, tickets and knowledge, where AI employees respond to requests once we feel they are skilled enough". This contradicts the 2026-11-24 decision "platform first, CRM later; tickets stay in the CRM". It overlaps with planned parts 3c-3d (cases, employee registration, backup mode, publish gate by checks). The owner was asked to decide whether tickets live in this platform or in the old CRM.
  - Owner's new framing, later the same day, NOT decided, nothing built: "it is not AI bot platform, it is CRM for RSG service after-sale flow". Most service happens in Telegram chats and groups; one Telegram bot only transfers data, Claude models analyse and respond. A "virtual office" with AI and real employees, clients, tickets, knowledge, and "self-educating" AI agents working from conversation records: a virtual CEO and a virtual HRD (names to be given by the owner). If accepted, it cancels the 2026-11-24 decision "platform first, CRM later; tickets stay in the CRM" and departs from the brief's rule that the core knows nothing about a specific business. Executor's suggestions to the owner: keep the generic core and build the CRM as a module on top; "self-educating" means the agent proposes changes and a person approves; build order tickets, then answer review, then virtual HRD, then virtual CEO. The owner was asked to confirm the change of direction.
- Admin language: Uzbek and Russian wordings were written by the AI and not reviewed by a native speaker.
- The owner is about to look at the screens in a browser (nobody has yet).
- The owner pastes the NeuronAI key and approves a test call; ffmpeg check on webname.uz.
- Not verified: no real NeuronAI call was made (costs money, needs the owner's request), so acceptance of Telegram OGG/Opus and the transcription time are unknown; the new admin screens were not opened in a browser; NeuronAI docs state no audio retention period and no rate limit numbers.
- Part 3c (review of bad answers) still waits for the owner's "ok".
- Update (answers to `docs/PRODUCT.md` section 9, later the same day): questions 1-7 and 9 are answered; only question 8 is open (product name, agents' names, id of the management group, day and hour of the weekly report). This supersedes the "eight remain open" line above and the open questions on catalogue source, ranking measures and agent names listed earlier (names remain open).
- Still to settle for ticket closing (question 3): when exactly the bot asks "is it solved?" and what happens after "No". Executor's proposal, not agreed: ask once per ticket, 30 minutes after an answer with no further message; "No" keeps the ticket open and tells the operators.
- Known conflict now has a planned fix: the `send_file` tool stores files on the server disk (`bots.files.disk`, `files:add`); the owner's answer to question 7 means switching to Telegram file id only (an Admin sends the file to the bot once and names it). Not yet changed.
- "Fluid" admin menu content: the owner has not confirmed the executor's reading as full width.

### Later the same day: migrations split, deploy guide, "education first" direction (uncommitted, git marker stays 0d440bd)

#### Done
- Owner's request: have the database engineer (dba agent) make separate migrations per model and prepare the project for loading to the server; once finished, the project goes to production and is developed step by step, tested on the server.
- The single migration `2026_11_24_000000_create_bot_platform_tables.php` is replaced by 22 files: one per table (`2026_11_24_000001` to `000021`) plus `000022_add_bot_live_foreign_keys` for the two circular foreign keys of `bots`. The split alone gives an identical schema (structural dump and stored SQL identical on SQLite; the same DDL statements generated offline for MySQL 5.7, 8.0 and MariaDB 10.3, 10.11); rollback all the way down works.
- Three changes beyond the split, all for MySQL/MariaDB: the unique index on `knowledge_document_revisions` renamed (default name was 66 characters, limit 64, it would have stopped `migrate` on the server); `conversation_cases.started_at` given `useCurrent()` (a not-null timestamp without default fails under strict mode on older MySQL/MariaDB); new index `conversation_cases(status, last_message_at)` for the two scheduler queries that scan open tickets across workspaces.
- New `docs/DEPLOY.md`: first install on webname.uz step by step, and the routine for later updates (backup first, only new migration files).
- The executor re-ran the tests (195 passing) and rebuilt the local demo database on the new migrations.
- `docs/PRODUCT.md`: new section 1a (learning mode), rewritten build-order table in section 8, questions 13 and 14 marked answered.

#### Decisions
- Rule change (executor's conclusion from the owner's request, told to the owner, not yet confirmed by them): before the first production install, schema changes still go into the original per-table migrations; after it, migrations that have run on the server are never edited and every schema change is a new migration file. This replaces the earlier rule "schema changes go into the baseline migration". `CLAUDE.md` and the saved memory were updated.
- Owner, new direction "Education first" (decisions through question dialogs, no code yet). Owner's words: first is education, where direct bot messages are just stored and redirected to a teacher, and in groups the bot just records the conversation.
  - In the first stage the bot does not answer clients by itself. A private message is stored and posted to the teaching group; the client gets a short line "your message is passed to a specialist"; a teacher replies in the group and the bot relays the reply to the client; each question with its human answer becomes learning material. In groups the bot only records.
  - Self-teaching analytics: every night the bot analyses the day's conversations and saves proposals in the panel, where the Admin reads, edits, accepts or rejects them; the Admin also gets a short Telegram summary with a link; weekly and monthly roll-ups.
  - HRD reports on real employees, weekly and monthly, are needed from this stage.
- New build order: E1 learning mode, E2 nightly proposals and summaries, E3 HRD reports, tasks for employees, catalogue and Sales agent, CEO agent. This replaces the owner's earlier choice "tasks right after part 1" (the executor told the owner so).
- Consequences told to the owner: the "is it solved?" question stays off in learning mode, so the "client's verdict" measure is empty in this stage; HRD counts only people marked as our employees.

#### Open items / next steps
- Not verified: nothing was run on MySQL/MariaDB or on the server; key length on old row formats, FULLTEXT behaviour and cascade deletes of a bot are unchecked. Nothing prunes `processed_updates`, `failed_jobs`, expired cache rows or old test conversations.
- Owner to confirm the migration rule change above.
- The platform is still uncommitted (HEAD is the old CRM), so putting it on the server needs a commit and push, or an archive upload.
- Still open: which Telegram group is the management group, and the day and hour of the weekly report (question 8).

### Later the same day: default admin from .env, git history reset (uncommitted)

#### Done
- Owner's request: "need default admin credentials in .env and seeder should seed it."
- New `database/seeders/AdminSeeder.php` creates the first panel admin from `ADMIN_EMAIL`, `ADMIN_PASSWORD`, `ADMIN_NAME` in `.env` (config `bots.admin.default`). `DatabaseSeeder` now only calls it, so `php artisan db:seed --force` is safe on the server. Behaviour: a person who already exists keeps their password and is only made an admin; empty settings create nobody; a password under 10 characters is refused.
- `.env` and `.env.example` got the three keys (empty). `docs/DEPLOY.md` step 1.9 now uses the seeder and tells the owner to remove `ADMIN_PASSWORD` from `.env` after the first login.
- New `tests/Feature/AdminSeederTest.php` (3 tests). Full suite: 198 tests, all passing on SQLite.
- Git history in this folder deleted and an empty repository created (branch `main`, no remote, no commits). A dry run shows 296 files would be added; `.env` and the SQLite file are ignored; a scan of those files for API-key and bot-token patterns found nothing.

#### Decisions
- Owner: "for git we will use another repository so clean existing." Asked what to clean, the owner chose "Fresh history here": delete the history in this project folder and start a new empty one with no remote.
- Consequence for this file: the `last-recorded-commit` marker `0d440bd` and all hashes cited in earlier entries refer to the old history, which no longer exists in this folder. The tag `crm-final` is also gone from this folder. The old CRM history is kept in `D:\OSPanel\home\crm-legacy` (branches `main`, `feature/staff-assistant`, `feature/warehouse-pricing-assistant`; all three commits verified there) and on github.com/ismatovbotir/crm-one. The new platform work was not pushed there.

#### Open items / next steps
- The owner has to give the address of the new repository. Nothing is committed or pushed (commit only when the owner asks).
- Earlier line "the platform is still uncommitted (HEAD is the old CRM)" is now out of date: HEAD has no commits at all.

### Later the same day: new remote, first commit pushed (`6ac6ce7`)

#### Done
- The owner added a remote themselves: https://github.com/RSGSOFT/crm.git (branch `main`). It already held the owner's own first commit `b23aede` "first commit" with only `README.md` (git shows it as a 16-byte binary file, probably UTF-16; left as it is, the owner was told).
- The owner said "commit". The whole project was committed as `6ac6ce7` "Add RSG Service CRM: Telegram bot core, admin panel, tickets and clients" (296 files) and pushed to origin/main; the remote head was confirmed to be `6ac6ce7`.
- Checked before committing: the staged files held no `.env`, no SQLite file, no `vendor` or `node_modules`, and no API-key or bot-token patterns.
- This is the first commit of the project in the new history. Everything recorded earlier today as "uncommitted" is now in `6ac6ce7`.

#### Decisions
- Marker note: `last-recorded-commit` now points to `6ac6ce7` in the new history. The old marker `0d440bd` and the hashes in older entries still refer to the old history (see the entry above).

#### Open items / next steps
- Uncommitted on top of `6ac6ce7`: `CLAUDE.md` (one decision line about the repository) and this file.
- Waiting on the owner: first install on the server by `docs/DEPLOY.md`, or build E1 (learning mode) first. The executor recommended installing first.
- Question 8 (management group, day and hour of the weekly report) is still open.

### Later the same day: owner's commit `b321692`; panel moves from Filament to Livewire + Tailwind (staged, uncommitted)

#### Done
- Owner's own commit `b321692` ("sdf sdaf asdf asd") updated `CLAUDE.md` and this file; pushed as the head of origin/main after `6ac6ce7`. Marker moved to `b321692`.
- Staged, not committed:
  - `.gitignore`: `CLAUDE.md` and `.claude/` are ignored and removed from tracking (they stay on disk; they remain in the history of `6ac6ce7` and `b321692`). `public/build` is no longer ignored and the compiled assets are staged.
  - Tailwind 4 through Vite: a Filament theme (`resources/css/filament/admin/theme.css`, `->viteTheme()`); `resources/css/app.css` scans our own views and Livewire components; `package-lock.json` added. Livewire 4.4 is now a direct requirement in `composer.json`.
  - Telegram bot from `.env`: `TELEGRAM_BOT_TOKEN` and `TELEGRAM_BOT_NAME` go through `BotSeeder` (called by `DatabaseSeeder` after `AdminSeeder`) into the new `App\Channels\Telegram\BotInstaller`, also used by `bots:create` and `bots:set-webhook`. The token is still stored encrypted in the database.
  - Webhook settings screen: `TelegramChannel::webhookInfo()` and `deleteWebhook()`; shows where Telegram sends updates, pending count and last delivery error; buttons connect / check / disconnect; token and secret never shown; admins only. Exists in the old panel (`/admin/settings/webhook`) and the new one.
  - Start of the Filament replacement: a hand-built panel on Livewire + Tailwind at `/panel`: layouts, login with rate limiting, logout, language switch, role-based side menu (`App\Panel\Menu`; items for screens not yet rebuilt link to the old `/admin` addresses), an overview page (open tickets, waiting for first answer, clients, our employees, latest open tickets) and Settings -> Telegram webhook. The old Filament panel keeps working.
  - Tests: `TelegramWebhookSettingsTest` (6), `PanelTest` (5). Full suite 209 tests, all passing on SQLite. New pages return 200 on the local server with the compiled stylesheet.
  - `docs/PRODUCT.md` build-order table has a new row for the panel replacement; `docs/DEPLOY.md` changed; `CLAUDE.md` (local only now) has sections on the new panel and the bot from `.env`.

#### Decisions
- Owner's words, in order: "claude.md and .claude folder should be in gitignore"; "for admin use tailwind and livewire so public/build should be in git"; asked what "no filement" meant, the owner chose "just not in git" for Filament's own style files, then "i need livewire and tailwind", then "no need filament replace with tailwind livewire admin panel". Result: the brief's "Filament from stage 3" is cancelled; the panel is to be the owner's own on Livewire and Tailwind.
- Bot token in `.env`: the owner asked "where is telegram bot token in .env and need menu on settings for webhook". This departs from the brief's rule that tokens live only in the database; done at the owner's request.
- Gradual replacement (screens moved one by one, Filament removed at the end) is the executor's choice, not the owner's.

#### Open items / next steps
- Nobody has looked at the new panel in a browser (the browser tool was not connected).
- Not yet moved to the new panel: tickets, clients, contacts, bots (settings, teach, test chat), knowledge, test questions, checks, chats, files.
- Composer reports 6 security advisories in 4 Symfony packages (routing, http-kernel, mailer, html-sanitizer); not updated, the owner was asked.
- Staged work is waiting for the owner's "commit".

### Later the same day: commits `590b10c`, `01516b2`, `18089ab`; one design code; Filament removed (uncommitted)

#### Done
- Committed and pushed, now the head of origin/main (marker moved to `18089ab`):
  - `590b10c`: start of the Livewire + Tailwind panel, bot and admin from `.env`, webhook settings, a simple public home page (the work listed as "staged" in the entry above).
  - `01516b2`: tickets moved to the new panel, with `chat_id` / `from_id` on the ticket page and a whole-chat switch; Settings -> Background tasks monitoring (cron, each scheduled task through `TaskMonitor`, queue, failed jobs).
  - `18089ab`: chats screen moved to the new panel with a voice-to-text choice on every chat; tags on chats; uuid in the addresses of clients and tickets.
- Uncommitted (117 changed files in the working tree):
  - One design code made by a designer agent: tokens in `resources/css/app.css`, about 30 Blade components in `resources/views/components/ui/`, `docs/DESIGN.md`, `tests/Feature/DesignCodeTest.php`; every hand-built screen rebuilt on them.
  - Clients and Contacts moved from Filament to `/panel` in that design.
  - Column `contacts.company_id` removed: a ticket's client comes only from its chat (a private-chat ticket has no client until an admin links one).
  - Clients created automatically: the first message in a Telegram group creates a client named after the group (`App\Crm\Clients::forGroup()`, `companies.auto_created`); a same-named group joins the existing client; the bot's operators' group never becomes a client; an unused automatic client is deleted when its chat is re-linked. New client fields `legal_name`, `inn`, `description`.
  - Conversations menu ("Suhbatlar") back in the Servis group for all roles, with a page for one conversation: every message, sender ids, links to tickets.
  - The last five Filament screens moved to `/panel` by a second agent: bots (list, settings, teach, test chat), knowledge, test questions, checks, files.
  - Filament removed completely: `app/Filament`, its provider, views, theme and public assets deleted; `filament/filament` removed from `composer.json`; `blade-ui-kit/blade-heroicons` required directly; `WorkspaceScope` moved to `App\Panel`; `/admin/*` redirects to `/panel/*`; language switch is now `POST /panel/locale/{locale}`.
  - Full suite: 230 tests, all passing on SQLite (re-run after each agent). All 15 panel pages return 200 on the local server; a search of app, config, routes, resources, tests, bootstrap and composer.json finds no mention of Filament.

#### Decisions
- Owner on tags: "admin can add tags for that groups as one chat can have several" (chats may be with clients, suppliers of the purchase team, or distributors, with order and technical support conversations).
- Owner on uuid: tickets will get a public link for the customer; the public page is not built.
- Owner on design: "panel/tickets and /admin/clients has different design let UI/UX designer agent make one design code", then "all in new panel design".
- Owner on contacts and clients: "for contacts no need to assign client in form as one contact can be in several clients' groups and directly write to bot. if conversation in telegram group create client according group name; other, admin will fill with inn, company name etc, some description; later add list of items or plan for sell agent. and bring back conversation menu; ticket menu - according conversation there would be created ticket by bot, it is later but still need it." Then "ok go on".
- This cancels the earlier owner rule "one Telegram user, one company". The list of items / sell plan per client and tickets created by the bot from a conversation are later work.

#### Stages and docs
- Behaviour changes made by the agents, for the owner to confirm: on the Teach page "Make live" and "Undo release" are fields with a browser confirm instead of modal windows, and the on-screen draft is saved before the publish gate is evaluated; lists lost click-to-sort; one blue primary button per screen; grey text slightly darker; destructive actions use the browser's confirm box; the check page refreshes as a whole every 5 seconds while a run is going.
- The "Filament 5 from stage 3" line in the brief is now fully replaced by the own panel (see the decision of the earlier entry).

#### Open items / next steps
- Not verified: nobody has seen any screen in a browser; nothing run on MySQL/MariaDB or with a real Telegram bot; the Uzbek and Russian wordings were written by the AI and not reviewed by a native speaker. `composer audit` still reports advisories in Symfony packages (not updated; owner asked earlier).
- Waiting on the owner: commit of this work; what the public ticket link should show; reports split by tag; question 8 (product name, agent names, management group, report time).
- Next planned after the panel: E1 learning mode (bot records and does not answer; private messages relayed through a teaching group).

### Later the same day: commit `1841b7a` pushed; panel move finished

#### Done
- The owner said "commit". `1841b7a` "Finish the Livewire + Tailwind panel; remove Filament; one design code" was made on `main` and pushed to https://github.com/RSGSOFT/crm.git (`18089ab..1841b7a`). 168 files: 76 added, 37 deleted, 53 modified, 2 renamed. All the work listed as uncommitted in the entry above is now in this commit.
- Contents: one design code (tokens in `resources/css/app.css`, components in `resources/views/components/ui`, `docs/DESIGN.md`); every screen in `/panel` (bots with settings, teach and test chat; knowledge; test questions; checks; files; clients; contacts); Filament removed and `/admin` addresses redirect to `/panel`; the conversation page `/panel/chats/{id}` back in the menu; contacts no longer belong to a client (the client comes from the chat); a Telegram group creates its client from the group name, with INN, legal name and description filled in later; `public/build` rebuilt.
- Before the commit: `php artisan view:clear`, `npm run build`, full suite 230 tests passing on SQLite. The staged files were checked: no `.env`, no SQLite file, no `CLAUDE.md`, no `.claude/`, no key or token patterns.

#### Open items / next steps
- Not verified: nobody has opened any screen in a browser; nothing has run on MySQL/MariaDB or on the server; no real Telegram bot; no real NeuronAI call.
- Waiting for the owner's word: "update" (Symfony security advisories from `composer audit`), "test" (one real NeuronAI call), what the public ticket page shows to a client, and the go-ahead for E1 (learning mode), the next planned part.

## 2026-11-28

### Done
- Commit `05507e0` "Tickets by subject (step 1), new groups wait for admin, voice by cron", pushed to https://github.com/RSGSOFT/crm.git `main` (`1841b7a..05507e0`, 50 files). Before the commit: styles rebuilt, 241 tests passing on SQLite, staged files checked (no `.env`, SQLite file, `CLAUDE.md`, `.claude/` or key patterns).
- New groups: `ChatPurpose::New`, `Clients::sortNew()` / `findOrCreate()`; on `/panel/chats` the admin sets type and tags and creates the client with a "Create client" button; a client suggestion is shown.
- Tickets by subject, step 1: `TicketDrafter` (tools `propose_tickets`, `draft_ticket`; model `BOTS_TICKET_MODEL`), `TicketTracker::openFrom()` / `merge()`, `TicketAnnouncer`, component `x-ui.modal`, column `conversations.tickets_from_message_id` (added to the original migration; server not installed yet).
- Voice by cron: scheduled task `voice:transcribe` (`VoiceBacklog`), `VoiceFailureReporter`, `Channel::forward()`, `ADMIN_TELEGRAM_CHAT_ID`; job `TranscribeVoiceMessage` removed. A voice message the bot replies to is still transcribed inside the reply (executor's decision, owner informed).

### Decisions
- A new person has no type (neither client's employee nor ours) until an admin sets it. This is the executor's reading of the owner's words, not yet confirmed.
- A new Telegram group waits for the admin (type, tags, "Create client"). This replaces the 2026-11-27 rule "client is created automatically from the group name".
- Tickets by subject: a ticket is one subject of one client; an AI agent decides new or continuation, writes a short title and a description; our own company's conversation is never the basis for a ticket. A message may continue any open ticket of that chat. The agent sorts in batches about a minute later. Order: step 1 (buttons and form), step 2 (automatic sorting), then learning mode.
- "Start ticket" on a message: Claude proposes one or several tickets in a pop-up window; one ticked = accept, several ticked = merge; the button is disabled on messages before the one pressed.
- Tickets merge only inside one chat (`chat_id`).
- When a ticket is created, the bot tells the chat its number and title.
- All panel pages use the full width.
- Voice transcription by cron, three attempts; after the third failure the recording and the service's error go to the administrator.
- Notes only, no code: in groups the bot's language should follow the conversation's language; Uzbek can be Cyrillic.

### Stages and docs
- Work belongs to the C1 part (tickets, clients, chats) of the CRM plan and the voice feature; stage 3 parts 3c/3d are still covered by C2/C1.

### Open items / next steps
- Step 2 of tickets by subject (automatic sorting every minute) waits for the owner's go-ahead; learning mode (E1) follows.
- Nobody has opened the screens in a browser; no real Claude, NeuronAI or Telegram call was made.
- "update" (Symfony advisories) and "test" still wait for the owner.
- Conversation language per chat is only a note; public ticket page not built.

### Done (later the same day)
- Commit `0333fdb` "Tickets by subject (step 2): the agent sorts messages every minute", pushed to https://github.com/RSGSOFT/crm.git `main` (`05507e0..0333fdb`, 13 files), after the owner said "step 2" and then "commit". Before the commit: styles rebuilt, 246 tests passing on SQLite, staged files checked (no `.env`, SQLite file, `CLAUDE.md`, `.claude/` or key patterns). The previous edit of this file went into the same commit.
- `App\Crm\TicketSorter` (tool `sort_messages`) and scheduled task `crm:sort-tickets` every minute, shown under Background tasks. With `bots.cases.auto_sort` on (`BOTS_TICKET_AUTO_SORT`, default on, off in `phpunit.xml`), a client's message in a client chat is saved with an empty ticket id and waits. Once a minute one Claude call per chat decides: continue an open ticket of that chat (description rewritten), new ticket (title, description, announced in the chat), or no ticket.
- Rules: our own messages never open a ticket; they join at once only when the chat has exactly one open ticket and nothing is waiting. A chat is sorted after 30 seconds of quiet, at most 30 messages per call; if the model fails for 10 minutes, the simple rule files the messages. Messages written before an admin made a group a client chat are not sorted.
- `TicketTracker` gained `attach()`, `placeSimply()`, `fileForSorter()`. New column `conversations.sorted_until_message_id` added to the original migration (server not installed yet).

### Stages and docs (later the same day)
- Still C1 (tickets, clients, chats). Step 2 of tickets by subject is done in code; learning mode (E1) is next.

### Open items / next steps (later the same day)
- No real Claude call was made for sorting, drafting or proposals; waits for the owner's "test".
- Nobody has opened the screens in a browser; "update" (Symfony advisories) waits.
- E1 (learning mode) needs the owner's go-ahead. Conversation language per chat (incl. Uzbek Cyrillic) is only a note; public ticket page not built.

### Done (evening)
- Live check of the ticket agent against the real Claude API (`claude-haiku-5-5`), after the owner said "test" (paid live calls) and then "commit". Made-up Uzbek chat of seven messages, all database writes rolled back:
  - "Start ticket" proposals: 2 correct proposals in 2-2.5 s.
  - "Fill with Claude": correct draft in 3.1 s.
  - Sorting agent, first run: 2 tickets (3.9 s); greeting and thanks left without a ticket; employee and first-answer time set. On later messages it joined a follow-up to the existing ticket with an updated description and opened a third ticket for a new problem (3.6 s).
- Flaw found and fixed: proposals returned English descriptions next to Uzbek titles. Prompts of `TicketDrafter` and `TicketSorter` now require the same language and script as the client's messages (Uzbek Latin or Cyrillic, Russian, English); a repeat run gave Uzbek descriptions. Observation: one description added a phrase the client did not literally say.
- Live call to NeuronAI: the key works, answer in 0.5 s for a 7-second recording. The recording was a synthetic English computer voice (WAV); the service detected Russian and returned nonsense, so this says nothing about quality.
- Cost: about eight small Haiku calls and one 7-second transcription.
- Commit `92d79df` "Ticket agent: title and description in the client's language and script", pushed to https://github.com/RSGSOFT/crm.git `main` (`0333fdb..92d79df`, 3 files; 246 tests passed before it). The previous edit of this file went into the same commit.

### Open items / next steps (evening)
- Not verified: OGG/Opus from Telegram and real Uzbek or Russian speech; needs a real voice message through a real bot. No real Telegram bot yet.
- Nobody has opened the screens in a browser.
- "update" (Symfony advisories) waits for the owner; E1 (learning mode) needs the owner's go-ahead.
- Conversation language per chat for the bot's fixed lines is only a note; public ticket page not built.

### Done (night)
- Security update, after the owner said "update" and then "commit". `composer audit` had reported five advisories in `symfony/http-kernel`, `symfony/routing` and `symfony/mailer`. Updated within 8.1: http-kernel and http-foundation 8.1.11 -> 8.1.13; routing 8.1.11 -> 8.1.12; mailer, mime and var-dumper 8.1.10 -> 8.1.12. `composer audit` is now clean. Only `composer.lock` changed; 246 tests passed; panel pages open on the local server.
- Commit `8f05ab9` "Update Symfony packages to patched releases", pushed to https://github.com/RSGSOFT/crm.git `main` (`92d79df..8f05ab9`, 2 files: `composer.lock` and the previous edit of this file).

### Open items / next steps (night)
- The "update" item is closed.
- Not verified: real Telegram bot and real voice check; nobody has opened the screens in a browser.
- E1 (learning mode) needs the owner's go-ahead. Conversation language per chat is only a note; public ticket page not built.

### Done (after midnight)
- The owner pasted a production error from the server (MySQL, database `rservice_db`): "Unknown column 'sorted_until_message_id'" when saving a chat as a client chat. This is the first sign that the project is already installed on a server with real data; the docs had said no server was installed.
- Cause (executor's mistake): on 2026-11-27 and 2026-11-28 new columns were written into the original create-table migrations, which an installed server never runs again (this applies to the `tickets_from_message_id` and `sorted_until_message_id` entries above, which say "server not installed yet").
- Commit `7ee8a56` "Add a catch-up migration for databases installed from earlier versions", pushed to https://github.com/RSGSOFT/crm.git `main` (`8f05ab9..7ee8a56`, 4 files). New migration `2026_11_28_000001_catch_up_installed_databases` adds every possibly missing column behind `hasColumn` checks: `conversations.tickets_from_message_id` and `sorted_until_message_id`; `companies.legal_name`, `inn`, `description`, `auto_created`; `uuid` on `companies` and `conversation_cases` with backfill and a unique index. The original conversations migration was returned to the form the server already ran.
- Checked on an old-shaped SQLite database (columns added, uuids filled, second run did nothing); 246 tests passed. Not run on MySQL: the server will be the first.

### Decisions (after midnight)
- From now on every schema change is a new migration file; existing migrations are never edited.
- New owner requirement, recorded in `docs/PRODUCT.md` section 4c, no code: the client form needs a list of products chosen from the system's products; knowledge must include product information and problem solutions. A proposal is recorded there (product catalogue, client's products, knowledge linked to a product). Open questions 21-23 are in `docs/PRODUCT.md` section 9.

### Open items / next steps (after midnight)
- The owner must run on the server after pulling: `php artisan migrate --force`, then `php artisan optimize`. Until then saving a chat as a client chat fails and the sorting task fails every minute; stop-gap: `BOTS_TICKET_AUTO_SORT=false`.
- Waiting for the owner: confirmation that the migration ran on the server; answers to questions 21-23.
- E1 (learning mode) needs the owner's go-ahead. Real voice check through a real bot not done; nobody has reported on the screens in a browser.

### Done (morning)
- Commit `64ef122` "Product catalogue, client products, knowledge by product; tickets by hand unless a client is switched on", pushed to https://github.com/RSGSOFT/crm.git `main` (`7ee8a56..64ef122`, 32 files; 251 tests passed). Four new migration files `2026_11_28_000002`..`000005`; no existing migration edited.
- Products page `/panel/products` (catalogue; admin edits, others read; a product is switched off, not deleted). Client form section for the client's products. Knowledge documents have a kind (general, about a product, solution) and a product. The ticket agent receives the client's equipment list.
- `companies.auto_tickets`: the sorting agent works only for clients switched on, starting from the next message after switching on. With the box off, a message joins a hand-made ticket only while it is the chat's single open ticket (executor's choice, owner informed).

### Decisions (morning)
- Answers to questions 21-23: store product, quantity and location per client; the catalogue is typed in the panel; the admin writes solutions now, the agent will propose them later.
- Per-client checkbox "create tickets automatically", off by default; when off, tickets only by hand (answer to question 28). Consequence: after the server migrates, automatic tickets stop for every client until the box is ticked.
- Owner's notes recorded in `docs/PRODUCT.md` section 4d, no code: partner as a third type of company; a client profile written as a prompt and summarised by Claude daily, weekly and monthly; a profile prompt of our own company in settings; the bot gives ideas from news in the management group; `/newticket` from our employee in a group works like the "Create ticket" button; Claude scores 1-10 whether a group is ready for automatic tickets; Claude creates knowledge from conversations (per client and global); data sent to Claude must follow personal-data rules.

### Open items / next steps (morning)
- The owner must run on the server: `php artisan migrate --force`, then `php artisan optimize`; confirmation that migrations ran is awaited. Until clients are ticked, no automatic tickets.
- Open questions 24-27, 29, 30 in `docs/PRODUCT.md` section 9.
- E1 (learning mode) needs the owner's go-ahead; real voice check through a real bot not done; no browser check reported.

### Done (midday)
- Commit `4581ad1` "/newticket: our employee starts tickets from a client's Telegram group", pushed to https://github.com/RSGSOFT/crm.git `main` (`64ef122..4581ad1`, 10 files; 255 tests passed). No schema change. `App\Crm\NewTicketCommand` and job `StartTicketsFromCommand` run after the webhook answers; `IncomingMessage` carries `replyToMessageId`.
- Rules: only our employees in client chats. Sent as a reply, the batch starts from the message replied to; sent on its own, it takes everything since the last ticket point of the chat (at most 30 messages). Tickets are created at once and announced in the group. If Claude finds nothing or fails, one ticket is still made from the batch. Without a client message the bot says to send the command as a reply. The bot does not answer the command itself.

### Decisions (midday)
- Answer to question 27 (owner): `/newticket` is the same point as the admin pressing the ticket button; behaviour as above.

### Open items / next steps (midday)
- Not verified in real Telegram. The bot's privacy mode must be off in @BotFather (or the bot a group admin), otherwise ordinary group messages are not delivered.
- Open questions 24-26, 29, 30 in `docs/PRODUCT.md` (partner type, client and company profiles, ideas from management news, knowledge from conversations, personal data).
- The server still needs `php artisan migrate --force` for the earlier commits; E1 (learning mode) and the real bot and voice check remain.

### Done (afternoon)
- Commit `c4cf173` "Company type; RSG groups; descriptions for the AI of a group, a client and our company", pushed to https://github.com/RSGSOFT/crm.git `main` (`4581ad1..c4cf173`, 30 files; 260 tests passed). Three new migration files `2026_11_28_000006`..`000008`; no existing migration edited. No new Claude calls.
- Company type: `companies.type` (client, partner, supplier, distributor), a select on the company form, a filter and a column in the list. Tickets open by themselves only for clients; for the other types only by hand.
- RSG groups: page `/panel/groups` and its form (our name for the group, responsible employee, description for the AI); admin edits, CEO reads, operator does not see it. Table `profiles` (brief written by a person; portrait reserved for Claude).
- "Description for the AI" on the client form; settings page "Our company"; headings to fill in. The ticket agent now reads the client's description together with its equipment.
- The `claude-api` agent wrote a design proposal for RSG groups (no code), recorded in `docs/PRODUCT.md` section 4e. It flagged that this was outside the agreed order E1 -> E2 -> E3 -> tasks.

### Decisions (afternoon)
- Answer to question 24 (owner): type field on the company, tickets automatic only for clients.
- Owner's request: an "RSG groups" menu, like clients but only our own groups, where Claude is told the group's aims, conversations, responsibilities and tasks ("let our AI developer agent develop the idea").
- Owner: build the groups page now, and the rest of the proposal together with nightly analytics (E2). Claude only proposes a profile change; an admin accepts.

### Open items / next steps (afternoon)
- The owner must run on the server: `php artisan migrate --force` (covers the earlier commits too); confirmation that migrations ran is awaited.
- Later steps of the proposal (daily notes, weekly portraits, readiness score 1-10, ideas from management news, knowledge proposals) wait for E2. Questions 26 (where news ideas go), 29 (knowledge from conversations) and 30 (personal data) are open.
- E1 (learning mode) needs the owner's go-ahead; real bot and voice check not done; no browser check reported.

### Done (evening, second part)
- Commit `dcc6b65` "Hide phone numbers and tax numbers from the model", pushed to https://github.com/RSGSOFT/crm.git `main` (`c4cf173..dcc6b65`, 7 files; 263 tests passed). No schema change. `App\Llm\Privacy\MaskingDriver` wraps every model driver in `LlmManager`; `PersonalDataMask` replaces phone numbers and INN/PINFL with placeholders in everything sent to the model and puts the real values back in the model's text and tool calls, so a lead is still saved with the real phone. Names are kept; prices and order numbers are left alone; the database is unchanged. Switch: `BOTS_MASK_PERSONAL_DATA`.

### Decisions (evening, second part)
- Answer to question 30 (owner, personal data): hide phone numbers and INN before sending to Claude, keep names.
- Answer to question 26 (owner, ideas from management news): the idea goes to the panel plus a short line to the admin, never into the group, at most one a day. No code yet; built with nightly analytics (E2).
- Executor's assumption, owner informed, not yet confirmed: knowledge from conversations (question 29) is always a proposal that an admin accepts.

### Open items / next steps (evening, second part)
- Limits told to the owner: a bare nine-digit local phone without a word like "tel" before it is not hidden (it could be a price); addresses and names in text are not hidden; voice audio goes to NeuronAI unmasked; masking was not tried against the real Claude API ("test" would cover one call). Whether clients must be told or asked for consent is the owner's decision and is open.
- The server needs `php artisan migrate --force` for the earlier commits.
- E1 (learning mode) and E2 (nightly analytics, with the profile steps) remain; real bot and voice check not done; no browser check reported.

### Done (night)
- Commit `3c77360` "Learning mode; working hours for tickets; image reader (AnyDesk, payments); video transcription", pushed to https://github.com/RSGSOFT/crm.git `main` (`dcc6b65..3c77360`, 44 files; 278 tests passed). Four new migration files `2026_11_28_000009`..`000012`.
- Learning mode (E1): bot setting "what the bot does" (answering by default, or learning) and the teaching group chat id. In learning mode a client's private message is not sent to the model; the question goes to the teaching group, and the client is told once an hour that a specialist will answer. A teacher's reply (our employees only, text only) is passed on by the bot. In groups the bot only records; "is it solved?" is not asked. Question-answer pairs are stored (`teaching_relays`) for the later self-teaching step.
- Working time for tickets: a ticket is counted from a working hour (`conversation_cases.work_started_at`); answer times on ticket pages are in working time; the "ticket created" message names the exact day and hour when the ticket is made outside working time. Default Monday-Saturday 9:00-18:00 Tashkent, set in `.env`. "Is it solved?" is not asked outside working days and hours.
- Image reader: `App\Vision\ImageReader` (kinds `anydesk`, `payment`, `other`; model Haiku), a per-company checkbox (off by default), the reading is saved with the message and shown as text. An AnyDesk ID read from a picture goes to the same group as a reply.
- Video: Telegram video, video notes and audio files go through the same transcription as voice.

### Decisions (night)
- The owner said "ok" to the previous stage; the executor took it as the go-ahead for E1 (learning mode).
- Our own employees still get model answers in private chats while learning mode is on (executor's decision, owner informed).
- Working-time rules are the executor's reading of the owner's words.
- Owner's requirements for pictures: in client groups an AnyDesk picture gives the ID to the group; other kinds need teaching; clients also send payment screenshots from a phone; "for image use haiku"; the first tool is AnyDesk. Owner's answers: the ID goes to the same group as a reply; reading is a per-company switch, off by default.
- Owner: the audio model can also transcribe video.

### Open items / next steps (night)
- The owner must run on the server: `php artisan migrate --force`; confirmation is awaited.
- Not built: the teachable list of image types and the queue of unrecognised pictures (step 2); what to do with a payment screenshot beyond recording it.
- Not verified: nothing above was tried with real Telegram, real Claude or real NeuronAI; NeuronAI accepting Telegram video files is unknown; no browser check reported.
- Next: nightly analytics (E2) with profile steps and knowledge from teacher answers; HRD reports (E3).

### Done (late night)
- Commit `a20afdc` "Fix teaching_relays migration on MySQL: index name over 64 characters" (and the chronology-only commit `abd0c3d`). The owner ran `php artisan migrate --force` on the server (MySQL, database `rservice_db`): migrations `2026_11_28_000001`..`000009` ran; `000010` (create `teaching_relays`) failed with error 1059, because the generated index name `teaching_relays_bot_id_teaching_chat_id_teaching_message_id_index` is 65 characters and MySQL allows 64. The failed run left an empty `teaching_relays` table on the server.
- Fix: the index is named by hand, `teaching_relays_question_index`, and the migration starts with `Schema::dropIfExists('teaching_relays')` so it can run again. Other index and foreign key names in the `2026_11_28` migrations were checked; none is over 64.
- Tests: `ManualTicketsTest` failed once only because the suite ran outside working hours. `phpunit.xml` now sets `BOTS_WORK_DAYS=1..7`, `BOTS_WORK_FROM=00:00`, `BOTS_WORK_TO=23:59`, so tests do not depend on the clock. 278 tests pass (SQLite).

### Decisions (late night)
- Deliberate exception to the rule "never edit an existing migration": migration `000010` never completed on any installed database, so editing it is safe.
- Lesson: SQLite tests do not catch MySQL identifier length limits; new index names need a manual length check.

### Open items / next steps (late night)
- The owner must pull on the server and run `php artisan migrate --force`, then `php artisan optimize`. Migrations `000010`, `000011`, `000012` should run. **Done the same night:** the owner pushed `a20afdc` after signing in to GitHub again and reported "migrated ok"; the server schema now matches the code.
- Real checks through the bot (Telegram, Claude, NeuronAI) wait for the owner's word "test".

## 2026-11-28 (continued)

### Done (employee cards)
- Employee cards, evening AI note and the Head of service role (stage: CRM direction C1 and later, outside the stage 0-4 plan), committed on 2026-11-30 as `1d562ee` (see below).
- Role `WorkspaceRole::Head`. Screens `/panel/employees` and `/panel/employees/{contact}` (`App\Livewire\Panel\Employees`). An employee is a contact with `kind = staff`. Admin writes the description (`profiles.brief`); the AI note is stored in `profiles.portrait` with `portrait_at` and `portrait_message_id`.
- `App\Crm\EmployeeNotes` and scheduler task `crm:employee-notes` (Claude Haiku, tool `write_employee_note`). The note holds facts with dates, no scores. It is written at 20:00 from the employee's conversations, reading the existing text and updating it.
- Migration `2026_11_28_000013`: `contacts.user_id`, `profiles.portrait_at`, `profiles.portrait_message_id`. In `phpunit.xml` working hours are 24/7.

### Decisions
- Owner's answers in a dialog: the Head manages the Service menu only; the AI note is read by Admin, CEO and Head; CRM access is given on the employee card.
- Owner's standing rule: the developer must argue with every idea with real reasons and remind about earlier decisions, because the owner changes ideas and forgets what was done.
- The executor's objections are recorded in `docs/PRODUCT.md`, section 4g: chats do not show calls and visits; daily rewriting loses history; overlap with HRD ranking; the AI writes directly, unlike "Claude proposes, Admin accepts"; telling employees; Head versus the Manager mark for tasks. Open questions 33 and 34.
- Owner asked whether audio transcription works. Answer: deployed, never verified with a real Telegram voice message.

## 2026-11-30

### Done
- Contact type "Our management" (`ContactKind::Management`), for our own chat groups; `ContactKind::ours()`; `Contact::isStaff()` is true for staff and management; `Contact::isManagement()`. Management counts as ours in all chat and ticket rules, like an employee. It appears on the Employees screen with a badge; only Admin writes its description; no evening AI note. No schema change.
- Employees work (above) committed and pushed as `1d562ee` "Employees: cards, evening AI note, Head of service role; contact type Our management". 284 tests pass (SQLite).

### Decisions
- Owner asked where a contact can be marked as CEO or owner of a company; there was no such place. Owner declined a three-question dialog; the executor chose defaults.
- Owner asked to transcribe videos too: already built on 2026-11-28 (`3c77360`); owner reminded. Limit 120 seconds; never checked with a real video.

### Open items / next steps
- Open question 36 in `docs/PRODUCT.md`: a "Position" field for contacts of clients (owner, director, accountant). Not built.
- Server still needs: `git pull`, `php artisan migrate --force`, `php artisan optimize`.
- Not verified: screens in a browser by the developer (Chrome extension not connected; the owner opened the page in their own browser); the AI note with real Claude.

## 2026-11-30 (continued)

### Done
- `/newticket` message removed from the chat (`97094e2`, pushed): `Channel::delete()` (Telegram `deleteMessage`, best effort). The command is deleted after its tickets are made and announced; if nothing was made it stays. The bot must be a group administrator with the "delete messages" right.
- Every picture described by Claude (`c3061d4`): `bots.vision.read_all` (`BOTS_READ_ALL_IMAGES`, default on). Every picture in every real chat is read once by Claude Haiku and shown as `[photo: description]`. With the switch off, the 2026-11-28 rule applies (only clients with the checkbox `companies.read_images`).
- Positions (`c3061d4`): table `positions` (migration `2026_11_30_000001`). Seeds: Head of service, Operator, Accountant, Import manager, Delivery, Management, with sample descriptions in four parts; it also sets positions from the head/operator login roles and from the management contact type. Screens `/panel/positions` (list, create, edit). `App\Crm\PositionAdvisor`: Claude Haiku proposes a description on a button press, a person takes it and saves. Position shown on the employee card and used in the evening AI note. `Contact::takesTickets()` now follows the position's checkbox: tickets may be assigned only to Head of service and Operator (first built by login role, moved to positions the same day).
- Employees list: position dropdown in each row; "Give access" / "Change" window (email, role, password chosen by the admin, at least 8 characters; admin only); sample descriptions and an "Insert the headings" button.
- 292 tests pass (SQLite).

### Decisions
- Owner: dynamic roles with an AI description field were proposed; the executor objected that free text must not decide CRM access and proposed fixed access roles plus a dynamic list of positions. Owner: "i agree".
- Owner's request "make access to cabinet to employees": reminded that access exists on the employee card since 2026-11-28; owner did not say which of three meanings was meant.
- Executor's objections recorded: photo reading costs per picture; phone masking does not work on pictures; in private chats a picture goes to Claude twice; a password chosen by the admin is known to two people.
- Owner mentioned further roles (Accountant, Import Manager, Delivery) and asked how users enter the cabinet and get passwords. Proposed, not built: a one-time Telegram link from the bot to set one's own password (open question 37).

### Open items / next steps
- Server needs: `git pull`, `php artisan migrate --force`, `php artisan optimize`; then set a position for every employee who should receive tickets, and give the bot the "delete messages" right in client groups.
- Open: question 36 (position of a client's contact), question 37 (Telegram link for passwords), and what "cabinet for employees" should mean.
- Not verified: screens in a browser by the developer; anything with real Claude or real Telegram.

## 2026-11-30 (continued, evening)

### Done
- One entity "role" instead of role plus position (`bd41502`, pushed). The table is still `positions` and the model `Position`; on screen it is "Roles" at `/panel/roles`. New column `positions.access` (`admin`, `ceo`, `head`, `operator`, or empty = no access); migration `2026_11_30_000002` sets access on the starting roles, adds the Administrator role, and gives every person who has a login the role matching the access they have today, so nobody's access changes on update.
- `App\Crm\RoleAccess`: the login of an employee opens what their role says; a role with no access closes the panel. The access window in the employees list and the card now ask only for email and password.
- Transcripts in our chats: in our own groups (operators, management, internal, teaching) the bot replies to a voice or video recording with its text once (`BOTS_VOICE_SHOW_IN_OUR_CHATS`, default on); never in client chats.
- 294 tests pass (SQLite).

### Decisions
- Owner asked "why we have role and lavozim?". The executor explained the split (role = CRM access, position = the job, read by the AI) and offered two ways to make it clearer. Owner: "merge them should be one entity role". This reverses the split the owner agreed to earlier the same day.
- Guards kept from the executor's objections: access is still one of four fixed levels checked by code; only an admin sets a role's access level; the head of service cannot give a role with different access to a person who has a login; nobody can change their own access.
- Owner: in our chats, write the transcription of voice and video as a reply to that message. Executor's objections: twice as many messages in a busy group; recognition mistakes visible to everyone.

### Open items / next steps
- Server needs: `git pull`, `php artisan migrate --force` (migrations `2026_11_30_000001` and `000002`), `php artisan optimize`; then set a role for every employee who should receive tickets.
- Open: question 36 (position of a client's contact), question 37 (Telegram link for passwords).
- Not verified: screens in a browser by the developer; anything with real Telegram, NeuronAI or Claude.

## 2026-11-30 (continued, night)

### Done
- Recording limits (`74f0d45`, pushed): Settings -> "Voice and video" (`/panel/settings/recordings`, admin only). Shortest and longest recording in seconds, separately for voice/audio and for video. New column `workspaces.settings` (json), migration `2026_11_30_000003`, class `App\Speech\VoiceLimits`, used by `VoiceListener`. Defaults unchanged (no lower limit, 120 s); panel ceiling 600 s.
- Tasks for the accountant (`74f0d45`, same commit): `ChatPurpose::Accounting`; table `tasks` (model `Task`), `positions.does_accounting` (on for Accountant), three new `conversations` columns; migration `2026_11_30_000004`.
  - `App\Crm\TaskFinder` (scheduler task `crm:find-tasks`): the model reads new messages of the accounting group and records requests to the accountant (tool `record_requests`). Any request to the accountant counts, not only agreements.
  - `App\Crm\TaskBoard`: announcement with "Done" / "Not yet" buttons; one reminder list every 30 minutes, Monday-Friday 9:00-17:00, the previous list deleted (scheduler task `crm:remind-tasks`). Only a person whose role does accounting is heard on the buttons.
  - Panel screen `/panel/tasks` (read only, everyone except operators).
- 300 tests pass (SQLite).

### Decisions
- Owner asked for a "min max" limit for voice and video transcription in Settings. Executor read it as recording length in seconds (an assumption, told to the owner). Objections: longer recordings may not fit the 15 s / 20 s time budgets (not tested with NeuronAI); video over 20 MB cannot be fetched from Telegram; this is not a spending limit.
- Owner described pipeline tasks for the accountant (send agreement, check power of attorney, check invoice, send waybill; data from Didox, API to be given) and asked only to brainstorm; nothing built. Executor's objections: signing likely needs E-IMZO on a person's computer; the CRM has no deal/order entity; scope widens beyond after-sales service; documents may originate in 1C. Recommendation: first watch-only (match Didox documents to clients by INN, remind), later editable pipelines.
- Owner: in the accountant group employees mainly ask for agreements; the bot creates a local item for the accountant and reminds in working hours 9:00-17:00 Monday-Friday; only the accountant can answer done or not yet; remind every 30 minutes. Asked tasks or tickets, owner said "what you prefer". Executor chose tasks (tickets would spoil client response numbers).
- Didox API docs (https://api-docs.didox.uz/ru/home): only two pages could be read (login, E-IMZO). Found: a partner token from the Didox account manager is required (header `Partner-Authorization`); separate test and production URLs; login by password exists (token lives 360 minutes; wrong passwords block the account); signing goes through the local E-IMZO program. Document sections not read: the site menu could not be loaded (Chrome extension not connected, a request to the menu endpoint was blocked by permissions).
- The local dev server was stopped by Claude Code for low memory and not restarted.

### Open items / next steps
- Server needs: `git pull`, `php artisan migrate --force` (migrations `2026_11_30_000003` and `000004`), `php artisan optimize`; mark the accountant group as "Accounting group"; give the accountant the Accountant role.
- Owner: connect the Chrome extension or send the Didox menu links; get the Didox partner token.
- Not built: manual `/task` command, closing a task from the panel, deadlines, holidays, link to Didox.
- Not verified: screens in a browser; anything with real Telegram, NeuronAI or Claude.

## 2026-12-01

### Done
- Stage 2/3 CRM work, bot in client groups, part A (`f9a0cf7`, pushed). Of the three parts (A, B, C) only A is built.
  - New column `conversations.auto_tickets` (empty = follow the client's setting, true/false = on/off for this group). Selector on `/panel/chats`; a switch takes effect from the next message. Added mid-work at the owner's request, for testing.
  - `TicketSorter` now waits 300 s of quiet (was 30 s) and for unread voice/pictures (at most 10 minutes).
  - Tool `sort_messages` gained `kind` (problem / order, stored in `conversation_cases.kind`) and an optional `question`. The bot may ask a clarifying question only if no staff member wrote, its last question was answered, and `clarifications_asked` < 2. It introduces itself once per 12 hours.
  - The ticket notice adds "a manager will take it and answer you soon" only for bot-made tickets with no staff reply yet.
  - Migration `2026_12_01_000001`. 305 tests pass (SQLite). Not checked with real Telegram or Claude.
- Bot in client groups, part B and request categories (`e18e43d`, pushed).
  - Closing: sorting agent tool `sort_messages` gained `solved`. A ticket closes on the client's thanks only if one of ours answered (reason `thanks`, `client_verdict` = solved). The chat gets "Ticket #N «title» is completed. Opened ..., closed ..." with a "Not solved" button (client only, 3 days) that reopens the ticket and tells operators. Automatic closes (thanks, "Yes" button, silence) assign the most active ticket-taking employee; manual closes keep the chosen owner.
  - AI report: new `TicketReporter` and scheduler task `crm:ticket-reports`. On open: an AI solution (from the client's words before our first answer plus knowledge search). After closing: a report with verdict (matched / partly / different / no_knowledge / not_in_chat), how it was solved, missing knowledge and a knowledge draft. Table `ticket_reports` (migration `2026_12_01_000002`). Two Haiku calls per ticket, only tickets younger than 48 h.
  - Visibility: Admin only (`BOTS_TICKET_REPORTS_TO_OPERATORS` opens it later). Block on the ticket page with "Add to knowledge as a draft"; screen `/panel/ticket-reports` with 30-day totals.
  - Request categories: tables `ticket_categories` and `conversation_cases.category_id` (migration `2026_12_01_000003`, seeds 11 categories: 8 orders with payment/delivery questions, 3 problems). Settings screen "Request categories" (`/panel/settings/categories`, admin only). The sorting agent gets the categories and local time, sets the ticket category and asks all missing points in one message; `clarify_max` raised to 3.
  - Starting category texts are in English, written by the executor; the owner should review them.
  - 311 tests pass (SQLite). Not checked with real Telegram or Claude.

### Decisions
- Owner described the bot in client groups (`docs/PRODUCT.md`, section 4h): a message is a problem or an order; 5 minutes after it the bot greets, introduces itself as the RSG bot and clarifies; it creates a ticket and tells the chat a manager will answer; it closes on "rahmat"; the ticket goes to the most active employee; an AI report; for phone/AnyDesk cases the employee reports through private Telegram. The executor listed conflicts with earlier decisions (learning mode where the bot only records in groups; the 15-minute backup wait; the `auto_tickets` checkbox; the 30-minute "solved?" buttons; owner = first replier) and proposed defaults. Work split into parts A, B, C; owner said "start A".
- Owner idea: for every ticket Claude makes its own solution from the knowledge base, and a report per ticket. Executor proposed two calls: on open, a solution; on close, a comparison with what staff did, a verdict, missing knowledge, and a knowledge draft for Admin. Stored in a table and shown on the ticket page; this becomes the core of E2. Executor's objections: chats miss calls and visits (closing needs a "how solved" line); the knowledge base is nearly empty; showing the AI solution to operators spoils the measurement. Recorded in `docs/PRODUCT.md`, section 6.
- Didox: not ready, no code, only notes. Executor found no official page on getting a token: probably requested from Didox support (partner token for the integrating system); the user key is likely obtained by the server through login with INN and password (from an unofficial SDK, not confirmed). To ask Didox: test environment, read-only access, request limits. The token goes to the server `.env`.
- Owner asked whether a daily report exists. Answer: no per-group or per-ticket report; only the 20:00 employee AI note and the accountant reminders.
- Owner answered the open question: the AI solution is hidden from operators for the first month (Admin only). Owner then said "start B".
- Owner asked for: a greeting by time of day in the client's language; the bot introduces itself as "Bot agent"; clarifying per kind of request. For scanners: brand (Newland, Mindeo, RSG), type (desktop, wireless, wired), quantity, payment method, delivery (no delivery: Yandex taxi paid by the client or the client's own car; if Yandex, ask location and contact and note in brackets that the client pays). Configurable categories for other products (printers, labels, receipt printers, POS, auto ID), not linked to the products table; the executor created the starting ones, the owner adds the missing. Built in `e18e43d`.
- Told to the owner: no question is asked if our employee answered within 5 minutes (earlier rule); phone numbers stay masked from Claude.

### Open items / next steps
- Server needs: `git pull`, `php artisan migrate --force` (migrations `2026_12_01_000001`, `000002`, `000003`), `php artisan optimize`; set a test group to "Bot: on"; `BOTS_TICKET_AUTO_SORT` must not be false.
- Owner: review the starting request category texts.
- Not built: part C (employee report through private Telegram for "not seen in chat" cases) and the nightly Admin summary. Didox token pending from the owner.
- Not verified: anything with real Telegram or Claude.
