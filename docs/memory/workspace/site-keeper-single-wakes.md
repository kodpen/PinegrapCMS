---
name: site-keeper-single-wakes
description: The Site keeper's single wakes (site_keeper_single_wakes.php, ws_site_keeper_wakes): the tool set_wake and its limits, one for a matter, taken once, a note's outside-words mark, pause and end
---

## What is a single wake?
- A run of a duty asks to be woken once more at a time, for one matter, with a note of up to 500 characters: a row of `ws_site_keeper_wakes`. The assistant gives time, matter and note; the site writes the duty (the run's own), the chain and the mark. `ws_site_keeper_wake_set()` with `$keep` false judges it all and writes nothing, for a route's dry run.
- `ws_site_keeper_wake_run()` is the tool: a keeper's job alone has it (`ws_assist_job_tools()`), 754 characters. It takes one time only; another rhythm is `propose_rhythm` (`site-keeper-rhythm-proposal.md`). The note and the matter keep the rule of a notebook's line (`ws_keeper_line_refusal()`): no secret, no customer's name, nothing of the duty's own text. The job's record says "Set a single wake".
- A run is told the hour it began at, as a job's brief names the day alone.
- Limits, one row of `config_text` (`ws_site_keeper_wakes`), changed by an administrator: 5 minutes to 90 days ahead, 20 waiting, 10 in a row.

## Why one for a matter?
- `living` is 1 while it waits and NULL after, under a unique key with `matter`: the md5 of the duty and the name in lower case with its spaces folded, so another spelling is the same matter.

## How is it taken?
- `job.php` on every tick (`ws_site_keeper_single_look()`), one small read when none is due. The UPDATE to `taken` clears `living` and its changed row decides who took it, so the run it makes can set the next one for the same matter.
- It starts the duty's own flow under the key `wake:<id>`; `ws_site_keeper_wake_of($run_id)` reads it back. The start counts as a time, whatever the duty's start box waits for.
- A duty that works, waits for a person or may not spend keeps the wake for later (`ws_site_keeper_start_until()`). One that wrote no run waits a minute more; one whose run did not end within a day is `dropped` and never begun again.
- Architect (2026-12-27): `chain` is 0 for a wake set by a run of the duty's own time, else one more than that of the wake that made the run. The site sets one itself for a run a ceiling cut (`site-keeper-carried-on.md`).

## How does an order in an order's note not come back as the keeper's plan?
- `outside` keeps with the note that its run knew words from outside (`ws_outside_words_read()`). The run it wakes is then marked. A duty with `after_web` is given only the records the note names, not its words (`ws_site_keeper_wake_note()`), and is not marked for it. A wake whose row is gone counts as marked (`ws_site_keeper_wake_marks()` in `ws_assist_job_start()`).
- The note stands in the run's first message as data, and is never kept as read (`site-keeper-checks.md`).

## What ends a waiting wake?
- Architect (2026-12-27): a duty that is gone or no longer allowed, and an ended keeper, in the same transaction as the write that takes it away (`ws_keeper_permission_write()`, `ws_site_keeper_move()`). A pause leaves it; on again, one more than a day overdue is dropped and not run.
- An administrator, from "Waiting wakes" (`ws_site_keeper_wakes_waiting()`, `ws_site_keeper_wake_remove()`).
- The summary counts what the site dropped itself (`ws_site_keeper_wakes_dropped()`), not what a person took away.
- Ended rows go after 90 days. A waiting one that nobody took for six hours counts as silence (`site-keeper-wakes.md`).

Tests: `tests/site_keeper_single_wakes_test.php`, `tests/site_keeper_wake_tool_test.php`.
Related: docs/memory/workspace/site-keeper-wakes.md, docs/memory/workspace/job-outside-words-mark.md
