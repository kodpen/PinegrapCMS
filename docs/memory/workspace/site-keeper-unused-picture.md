---
name: site-keeper-unused-picture
description: "A run of the Site keeper that drew a picture for an article that was refused or dismissed: it counts as nothing changed, and the picture goes to the Recycle Bin; which pictures stay"
---

## How does a run end that drew a picture and had its article refused?
- As `nothing`, not `changed`: `ws_keeper_run_unused()` (`includes/workspace/keeper_unused_picture.php`), asked in `ws_assist_job_settle()`. Before, the picture alone made it "Made changes", and its report and the next wakes counted it as work done.
- Only where a new record or product was refused (`record_refused`, a second article on a subject, a claim nothing read bears out) or left out (`full`, `waits`), nothing was proposed or applied, and all it made are pictures. A duty asked for a picture alone still ends `changed`.

## What becomes of the picture?
- It goes to the Recycle Bin when the run ends (`ws_keeper_pictures_clear()`): all pictures of a run that ended on `nothing`; else those a dismissed card offered and no other card has, also when the run's other article was applied. An applied change names the public file in `to` and keeps the job's id (`m1`) in `put`: both are read.
- It stays when it was renamed, moved or drawn over, when the site shows it (`ws_assist_picture_on_site()`), when a row or a text of the Workspace has it (`ws_keeper_picture_held()`; the like function of a deleted conversation is closed to a job, `tests/assistant_conversations_test.php`), and when any change that waits offers it.
- A run cut short or failed keeps its pictures: its next try takes them along.
- Only the Site keeper's runs. A person's flow box keeps all it made (`workspace-flows-assist-made.md`).

## What was tried?
- On a sandbox (confirmed 1, 2026-12-28): refused, dismissed, waiting, posted in a channel, renamed, applied, named by a task, a note, a message, a page or another card, a picture alone, a person's flow; two articles with a picture each and with one for both, applied and dismissed in either order. Tests: `tests/keeper_unused_picture_test.php`.

Related: docs/memory/workspace/workspace-flows-assist-made.md, docs/memory/workspace/job-post-with-cover.md, docs/memory/workspace/site-keeper-overview.md
