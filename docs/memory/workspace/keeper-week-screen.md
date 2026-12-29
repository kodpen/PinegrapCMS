---
name: keeper-week-screen
description: "This week" on the Site keeper's screen (site_keeper_week_screen.php): the starts of seven days with "Skip", what a duty takes in a month; "What it takes" in the permission
---

## What does "This week" show?
- A card between "Duties" and "Latest runs", a fold a duty from `ws_keeper_week()`: what it does, each start with "Skip" or "Do not skip", the events that start it too, and `ws_keeper_cost()` in a sentence. The closed fold says how many starts, how many are skipped, and "takes more than expected" where 30 days took over twice the estimate; runs a person asked for (`asked_by`) are left out of it.
- Paused, the keeper or the duty: no button, as nothing starts. More than 14 starts: the next 14 stand there and a line says so.
- The site's changes of the day used up: a line above the duties says so (`site-keeper-day-changes.md`).
- "Not started": a duty with a time of its own and no row of the scheduler (`made` of `ws_keeper_week()`). Its publishing failed as it was allowed, so the plan's times are no promise; the line leads to "Change".

## How is a start skipped?
- `ws_site_keeper_week_skip` and `ws_site_keeper_week_start` with the key `duty:time`; the time is cut off at the last colon. `ws_keeper_skip()` takes only a time the week names. The answer is the card (`part`), so open folds stay open and the focus goes to its heading; the page's script needed nothing new.
- A skipped start is no next one: `ws_site_keeper_next_wakes()` gives the first that stands (`ws_keeper_wake_unskipped()`), so the band and the duty's row name that. They are drawn with the page, not with the card: right after "Skip" they still name the old time.

## Where else is the cost told?
- "What it takes" among a duty's facts, on the step "Permission" before it is allowed and in the permission as it stands: the estimate alone (`ws_keeper_cost_expected()`, pure). What it really took is on "This week".

## How fast is it? (sandbox, 2026-12-28)
- The card: 11 queries with five duties, 5 ms, 12 KB, three of them for the changes of the day (0.4 ms, 2026-12-29); a query for each live duty reads its rows (`ws_site_keeper_wake_rules()`). No script or stylesheet was added.

Tests: `tests/site_keeper_week_screen_test.php`, `tests/site_keeper_week_test.php`, `tests/site_keeper_wakes_test.php`.
Related: docs/memory/workspace/site-keeper-oversight-parts.md, docs/memory/workspace/keeper-running-screen.md, docs/memory/workspace/keeper-permission-step.md
