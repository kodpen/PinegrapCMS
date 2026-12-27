---
name: site-keeper-single-wakes
description: The Site keeper's single wakes (site_keeper_single_wakes.php, table ws_site_keeper_wakes): the tool set_wake and its limits, one for a matter, taken once, the outside-words mark of a note, pause and end
---

## What is a single wake?
- A run of a duty asks to be woken once more at a time, for one matter, with a note of up to 500 characters: a row of `ws_site_keeper_wakes`. The assistant gives time, matter and note; the site writes the duty (the run's own), the chain and the mark. `ws_site_keeper_wake_set()` with `$keep` false judges it all and writes nothing, for a route's dry run.
- Limits, one row of `config_text` (`ws_site_keeper_wakes`), changed by an administrator: 5 minutes to 90 days ahead, 20 waiting, 10 in a row.

## Why one for a matter?
- `living` is 1 while it waits and NULL after, under a unique key with `matter`: the md5 of the duty and the name in lower case with its spaces folded, so another spelling is the same matter.

## How is it taken?
- `job.php` on every tick (`ws_site_keeper_single_look()`), one small read when none is due. The UPDATE to `taken` clears `living` and its changed row decides who took it, so the run it makes can set the next one for the same matter.
- It starts the duty's own flow under the key `wake:<id>`; `ws_site_keeper_wake_of($run_id)` reads it back. The start counts as a time, whatever the duty's start box waits for.
- A duty that works, waits for a person or may not spend keeps the wake for later (`ws_site_keeper_start_until()`). One that wrote no run waits a minute more; one whose run did not end within a day is `dropped` and never begun again.
- Architect (2026-12-27): `chain` is 0 for a wake set by a run of the duty's own time, else one more than that of the wake that made the run.

## How does an order in an order's note not come back as the keeper's plan?
- `outside` keeps with the note that its run knew words from outside (`ws_outside_words_read()`); the run it wakes is marked before its first request, as `job-outside-words-mark.md` says of a working note.

## What ends a waiting wake?
- Architect (2026-12-27): a duty that is gone or no longer allowed, and an ended keeper, in the same transaction as the write that takes it away. A pause leaves it; on again, one more than a day overdue is dropped and not run.
- An administrator, from "Waiting wakes" (`ws_site_keeper_wakes_waiting()`, `ws_site_keeper_wake_remove()`).
- Ended rows go after 90 days. A waiting one that nobody took for six hours counts as silence (`site-keeper-wakes.md`).

Tests: `tests/site_keeper_single_wakes_test.php`.
Related: docs/memory/workspace/site-keeper-wakes.md, docs/memory/workspace/job-outside-words-mark.md
