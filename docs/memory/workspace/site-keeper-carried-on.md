---
name: site-keeper-carried-on
description: The site carries on a Site keeper's run that a ceiling cut (site_keeper_carry_on.php): one single wake of its duty, when none is set, ten in a row, what each turn is told it has left
---

## What happens after a run that a ceiling cut?
- Owner (2026-12-28): the site goes on with it. A run cut by its tokens, records, calls, turns or time that moved on (`ws_keeper_moved_on()`) gets one single wake of its duty at the shortest distance of the limits (5 minutes), so a list longer than a run is through the same day and not after days.
- `ws_keeper_carry_on()` writes it as the job settles, also where its proposals wait for a person, once a job.
- None: cut by a pause, the day's share or a silent model; stopped, undone, no change left or other words (`site-keeper-carry-refused.md`); not moved on; a rehearsal; a run with a person's order; a run for one matter (`ws_keeper_goes_through()`: a wake the run had set, an event where the duty has a wake by the clock), whose event or order the next run would not know.

## How is it known from a wake the assistant set?
- No column: its matter is a name with a control character (`WS_SITE_KEEPER_WAKE_CARRY`), which the tool's words cannot hold, and `ws_site_keeper_wake_carries()` compares the key. The unique key of a matter so lets one wait for a duty.
- Its note is the site's fixed sentence and is not given to the run; the mark of words from outside is kept in the row.

## What if a run of the list sets a wake of its own?
- It has not ended the list: `ws_site_keeper_wake_run()` keeps `config.keeper.more`, also where the wake was refused for the limits, and `ws_keeper_pass()` counts the run like a cut one, with all it opened as done.
- The wake's run goes on with the list and has its note too: `config.keeper_run.in_list`, written with the job (`ws_keeper_wake_in_list()`). Where the list came to its end in between, it looks at its one matter alone.
- Due within an hour, that wake is the one that goes on and the site writes none beside it. A later one is taken for another matter, and a cut run gets the site's as well.
- The site cannot tell why a wake was set. One for another matter leaves the list open for one run more, which begins in the middle: harmless.
- Such a run still counts as the last look at the site (`ws_keeper_last_look()`), or a duty that sets a wake every day would be told ever older changes.
- The wake of an article (`ws_keeper_article_of()`) is neither: its run closes no list, and a cut run is carried on beside it.

## How many follow one another?
- The assistant's and the site's together, by the limit "chain" (10): the site's end after ten, the tool refuses after eleven. Then the duty's own time goes on where the list stood.
- The list closes when a run ends uncut and asked for no wake; that takes a waiting one of the site's away. A failed run does not.

## Paused, or the share used up?
- It waits as any single wake (`site-keeper-single-wakes.md`). "Waiting wakes" shows it as going on with a cut run, with "Remove"; once removed it is not set again for that run.

## What is a turn told?
- Each tool's answer has `run`: the turns and calls left. From four left on: finish the record at hand, write the note, set a wake, answer. The figures are not kept as read, so no text may rest on them. An application agent works outside and is not told.

## How long does a long list take where the cron runs once an hour?
- One run an hour. Sandbox, the real runner, a stand-in model, 95 products of one a turn, the job once an hour and up to four rounds in it (confirmed 1, 2026-12-28): cut by its turns 31, 32, 32 and 3 opened at 09:59, 11:02, 12:04 and 13:07, the record of each seam read twice; ended early with a wake of its own 29, 30, 30 and 6, none twice. With one round of 20 seconds an hour a run does not get through in its 30 minutes and fails.

Tests: `tests/site_keeper_carry_on_test.php`, `tests/site_keeper_context_test.php`.
Related: docs/memory/workspace/site-keeper-goes-on.md, docs/memory/workspace/site-keeper-ceilings.md
