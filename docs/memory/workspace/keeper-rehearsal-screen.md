---
name: keeper-rehearsal-screen
description: "Rehearse" on the Site keeper's screens (site_keeper_rehearsal_screen.php, site_keeper_rehearsal.js): where it stands, what it says before the press, what it found and who reads it
---

## Where does "Rehearse" stand?
- On each duty's card of the step "Permission", for the plan that is proposed, and in the duty's fold of "This week", for the one that is allowed. While a changed plan waits it is not on "This week": `ws_keeper_rehearse()` takes the proposed plan first, so the fold would show another duty's result.
- Before the press it says that it only reads, changes and sends nothing, and whose tokens it takes (coordinator, 2026-12-28).
- On the step "Permission" the channel chosen on the page goes with it: a first plan has none of its own yet, and a rehearsal without one is refused.

## How does the page learn that it ended?
- `site_keeper_rehearsal.js`, a second source of the `site_keeper` bundle, asks every five seconds with `ws_site_keeper_rehearsal`, and only while a place carries `data-job`; also for one that was under way as the page opened. Each ask carries the assistants' requests on (`ws_assist_kick_later()`).
- A rehearsal open past the box's longest time is stopped by that ask: the hourly look stops runs, not trials.

## What does it show?
- What it wanted and may not, how many changes it would have made, what it takes in a month, the assistant's own words, each change with its fields, and the job record in a fold.
- The words are `said.text` of the job, not its summary: that one says "None of the proposed changes was applied", as a rehearsal's proposals are held. For the same reason the record's pill and its figures "applied" and "rejected" are left out.
- A record is named and a field shown only as the person may read them (`ws_changes_map()`, `ws_keeper_run_record()`).

## How fast is it? (sandbox, 2026-12-28)
- A found rehearsal takes about 20 queries, so the page draws the newest alone (`ws_keeper_rehearsal_last()`), whatever the number of duties. Its read names `flow_id = 0`, or it uses no key.

Tests: `tests/site_keeper_rehearsal_screen_test.php`, `tests/site_keeper_week_test.php`.
Related: docs/memory/workspace/site-keeper-oversight-parts.md, docs/memory/workspace/keeper-week-screen.md, docs/memory/workspace/keeper-permission-step.md
