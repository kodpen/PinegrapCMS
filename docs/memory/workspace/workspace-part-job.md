---
name: workspace-part-job
description: The general job (job.php) loads the Workspace part "job": the looks that say whether anything is due; the whole module is loaded only on a tick with work; why no runner is a door
---

## What does the general job load of the Workspace?
- The part `job` of `ws_parts()` (`includes/workspace/parts.php`): the looks, functions that answer "is anything due?" with small indexed reads. When a look says yes, `job.php` requires `includes/workspace/bootstrap.php` and calls the runner. Before, every tick of a site with the Workspace on compiled the whole module, 45 MB without OPcache, also with nothing due (153 MB at its peak on PHP 8.3, 107 now; PR #20686).
- Looks whose runner's file is large are in `includes/workspace/job_looks.php`, which `bootstrap.php` does not load.
- A tick with work still loads the whole module, once, under the raised limit (`platform/request-memory-limit.md`). The memory test's line is the tick with nothing due (ceiling 93 MB of bare load); the whole module is held by its Site API line.

## Why is no runner a door?
- Followed call by call, `ws_scheduled_run()`, the reminders, the waiting messages, the tags' backfill and the mail passes each reach about 345 of the module's 351 files: followed by name, `ws_tokens_normalise()` reaches `ws_change_types()`, which names every kind the assistants write. Loaded, those files come only when the catalogue is read (`workspace-assistant-load.md`); the runners still need about 219 others, too many for a part.
- `ws_link_preview_run()` was a door until it asked who wrote the message (`link-preview-written.md`), which takes the assistants' files.

## Which passes outside the Workspace loaded it on every tick?
- The surveys' escalation (`pg_feedback_escalation_run()`) and the received WhatsApp files (`pg_whatsapp_media_run()`): they read their due rows first now and load the module for a row alone. One pass that loads it before its rows are read costs the whole saving.

## How is a pass added to the general job?
- Give it a look, make the look a door of `job`, and load `bootstrap.php` behind it.
- The look and the pass take their condition from ONE function (`ws_agent_wakes_due_where()`, `ws_mail_send_orphans_from()`, `ws_scheduled_due_where()` …), in a file both the part and `bootstrap.php` load. A look narrower than its pass leaves work undone in silence.
- What a pass does on every run even with nothing due (a clean-up, a stamp) stays outside the look, or the look asks for it too.
- `tests/workspace_part_job_test.php` holds each pair and runs the look's SQL with a row due and with none.
- Code that runs later in the tick, the dispatched job included, may not take one `ws_` function for the whole module: it loads what it calls.

Related: docs/memory/workspace/workspace-parts.md, docs/memory/platform/request-memory-limit.md, docs/memory/platform/scheduled-job-resume.md
