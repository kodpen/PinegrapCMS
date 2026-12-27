---
name: site-keeper-alone
description: The Site keeper's run without a person: what it applies by itself, the guard right before the write, words from outside, the record lock, the name on every row it writes, what is not covered
---

## How does the Site keeper apply a change by itself?
- Through `ws_change_apply()` with `'assist'`, a person's press with its checks, Undo and log. `ws_keeper_apply()` (`site_keeper_apply.php`) is the one door: `ws_assist_apply_at_once()` hands every change of a keeper's job to it.
- `ws_keeper_apply_why()` answers why not, by a code, and reads everything anew. It is asked before the change is taken and again right before the write (`ws_keeper_write_refused()` in `ws_change_apply()`), so a pause, a narrowing or a colleague's edit in between still counts.
- What is held stays a proposal with the reason on its card ("Not applied yet: …") and in the job's record (`why` is `keeper_<code>`).

## What holds a change?
- The job, its run or the keeper was stopped; the permission does not hold it any more; the trial week runs; `WS_SITE_KEEPER_ALONE` is false (every change is then a plain proposal).
- The run did not open the record, or a field it writes moved since it was opened. The marks are kept per field as the record is read (`ws_keeper_read_keep()`, `keeper_read` of the job's config): `from` of the change is read at the answer, which is too late.
- The page is open in somebody's editor (`designer_page_lock`).
- A person replaced what the keeper wrote there last, an Undo included: it never writes that field again by itself until a person applies one of its proposals (`ws_keeper_replaced()`, marks in the change's snapshot under `keeper.wrote`). The summary says so.
- The same new record was just made by the same run, one at work at the same time, or the duty's run before that was cut (`ws_keeper_made_already()`).

## What may it still do after words from outside?
- Architect (2026-12-27): only work inside the team (`ws_keeper_team_kinds()`). Every other kind waits, a new one too, and so does a tier 3 change, unless a person turned the duty's `outside_texts` on. `ws_keeper_outside_waits()` is the one place; the permission's list of kinds, fields and allowed values, when it comes, is asked there first.
- So a duty that approves comments waits for a person until it has that switch or that list.

## Whose name stands on what it writes?
- "Site keeper, run 12, permission 3": the audit trail's username, the activity log's user and the decision under the card. `ws_keeper_as_run()` sets it and takes it back. The change's snapshot keeps run, job, duty and revision under `keeper`; the job's config `keeper_run` keeps duty, revision at the start and what woke it.
- A notification names the Site keeper as who did it; its row has no place for the run. "Undo this run" on the card puts the run back.

## Whom does it ask?
- Nobody. `ask_question` is not given, its prompt says that nobody answers, and a reply on its card is not read as an order.
- A job that only has proposals left holds no run up; the next one starts beside it: `site-keeper-waiting.md`.

## What is not covered?
- Known: only the page editor tells the server that a record is open. A person who opened a product's or an offer's screen and saves after the keeper wrote can overwrite it; the change's row still says what the keeper wrote. Closing that takes a beat of every screen, so a schema step.
- A further check of a change is one line in `ws_keeper_held_more()` and its sentence in `ws_keeper_why_said()`.
- Between the last look and the write lie the milliseconds of the writer itself.
- A field a change cannot read back (one with no column) is not compared.

Tests: `tests/site_keeper_apply_test.php`, `tests/site_keeper_run_test.php`.

Related: docs/memory/workspace/site-keeper-gate.md, docs/memory/workspace/site-keeper-waiting.md, docs/memory/workspace/job-outside-words-mark.md
