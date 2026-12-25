---
name: workspace-part-job
description: The general job (job.php) loads the Workspace part "job": the looks that say whether anything is due; the whole module is loaded only on a tick with work; why no runner is a door
---

## What does the general job load of the Workspace?
- The part `job` of `ws_parts()` (`includes/workspace/parts.php`): the looks, functions that answer "is anything due?" with small indexed reads. When a look says yes, `job.php` requires `includes/workspace/bootstrap.php` and calls the runner. Before, every tick of a site with the Workspace on compiled the whole module, 52 MB without OPcache, also with nothing due.
- A tick with work still takes the whole module, under the raised limit (`platform/request-memory-limit.md`).

## Why is no runner a door?
- Followed call by call, `ws_scheduled_run()`, the reminders, the waiting messages, the tags' backfill and the mail passes each reach about 345 of the module's 351 files: a message's words go through `ws_tokens_normalise()` to `ws_change_types()`, which names every kind the assistants write. Without the assistants' files 219 are left.
- `ws_link_preview_run()` needs two files and is a door.

## How is a pass added to the general job?
- Give it a look that asks what its runner asks first, make the look a door of `job`, and load `bootstrap.php` behind it. A look says yes too often rather than too seldom: the runner decides again.
- Code that runs later in the tick, the dispatched job included, may not take one `ws_` function for the whole module: it loads what it calls.

Related: docs/memory/workspace/workspace-parts.md, docs/memory/platform/request-memory-limit.md, docs/memory/platform/scheduled-job-resume.md
