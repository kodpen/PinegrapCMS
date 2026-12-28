---
name: keeper-running-screen
description: The Site keeper's screen once something is allowed (site_keeper_running.php): the status band, "Duties", a person's pause of one duty, what is seen where the keeper is not offered any more
---

## When is it shown?
- As soon as something is allowed, also while a changed plan waits (the band leads to it) and also where the keeper is no longer offered: what is allowed can be paused and taken away anywhere (`ws_keeper_screen_view()`).

## What does the band say?
- On or Paused with its switch, the assistant, the trial week with "Start now", why no duty starts (`ws_keeper_running_stop()`), today's use against the share as a bar, the share as a field. An allowance that could not be read draws no bar: it is no day used up. A figure kept from the day before says nothing: only a start asks anew, never a look at the screen.
- A changed share makes a waiting plan old, so the band names only a plan that can still be allowed (`ws_keeper_proposal()`).
- An assistant whose test does not hold any more (`ws_site_keeper_assistant_refusal()`) starts nothing until a person acts: the band says it and no wake is shown. Before, the screen read "On" with a next wake for days (PR 22711).
- What its assistant lacks to be called (paused, no key that opens, no application; for Pinegrap AI the first of `ws_ai_missing()`), with "Settings" (`ws_keeper_running_lack()`), in place of any other reason. A start does not ask it, so the wakes stay shown: such a request waits a day and fails. Before, the band read "On" and nothing else (#22897).
- The next wake with its duty's name, and each duty's own in its row, from the engine's rows (`ws_site_keeper_next_wakes()`). `ws_keeper_wakes_ahead()` leaves out a duty paused by itself: its row keeps a time and starts nothing. A duty that waits for events alone has none.
- A single wake that comes sooner than the duty's own time is the next one (`ws_keeper_wakes_with_single()`).

## What is "Waiting wakes"?
- The single wakes the keeper set (`site_keeper_wakes_card.php`, over `ws_site_keeper_wakes_waiting()`): time, duty, note as plain text, whether it was written after words from outside, "Remove" without a question. One whose time has passed waits for a pause to end or the share to come back, and says so.

## What does a duty's row say?
- Its rhythm, its last run with the work card's own pill, seven days in figures (`ws_keeper_figures()`), how often the records it made were read in them (`keeper-duty-worth.md`), "Pause" or "Go on", "Remove" with a question. The figures come from the site's rows, never from an assistant's words.
- "Change" leads to the step "Duties". A duty that is allowed has no bin there: left out of a new plan it would stay allowed, so it is removed on this list, at once (`ws_keeper_narrow()`).

## How does a person start a duty or give it an order?
- "Run now" in the row and "Tell the keeper" under the list (`site_keeper_asks.php`), only while the keeper is at work and for a duty that can and is not paused; the acts call `ws_keeper_run_for()`. An empty order is refused, as it would run the duty's own text.
- The answer says that it started: the run's record is made a moment later, and a page only drawn anew looked as if nothing had happened.
- One press has one token (`once()` in site_keeper.js): the same order again after a lost connection finds its run, after a success a press is a new order.

## What is a person's pause of one duty?
- `ws_keeper_duty_pause()` beside `ws_keeper_duty_resume()` (`site_keeper_allowance.php`): the mark of a duty paused for its failures, with who paused it under `by`, so that no text says it failed.
- A run at work stops before its next tool call or write: `ws_keeper_job_stop()` answers `duty_held`, which counts as no failure. The other duties go on.

## How fast is it? (sandbox, 2026-12-27)
- 78 queries with three duties, about 45 ms, 185 KB; one query reads the last run of every duty.

Tests: `tests/site_keeper_asks_test.php`, `tests/site_keeper_running_test.php`, `tests/site_keeper_allowance_test.php`.

Related: docs/memory/workspace/keeper-permission-step.md, docs/memory/workspace/keeper-setup-screen.md, docs/memory/workspace/site-keeper-overview.md
