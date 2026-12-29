---
name: site-keeper-oversight-parts
description: How people stay over the Site keeper: "Rehearse", "This week" and "Skip", a duty's cost a month, "Copy the duties", the look at the permission every 90 days; functions for its screen
---

## What does "Rehearse" do?
- `ws_keeper_rehearse($viewer, $key, $now)` (`site_keeper_rehearsal.php`): the duty of the proposed plan, else of the allowed one, runs once over the last seven days and writes and sends nothing. `ws_keeper_rehearsal($viewer, $job_id)` gives what it read, would have changed, which rights it lacked, its tokens and what they make in a month; only to who started it.
- It is a trial of the assistant box (`workspace-flows-assist-trial.md`) with node `~k<job>`; the gate gives the lower of the duty's plan and of what the person may do (`ws_keeper_rehearsed()`). One at a time.
- Owner (2026-12-27): it counts on the person who starts it. So "Use by person" takes these jobs in, the flows' share and the keeper's leave them out. A box's own "Try" counts as before.

## What is "This week"?
- `ws_keeper_week($keeper, $now)` (`site_keeper_week.php`): each allowed duty with the wakes of seven days, at most 14 named (`often` beyond that), the events that wake it, and whether it is paused. It asks for nothing: no answer means it goes on.
- The times come from the scheduler's own rows, one for each wake (`ws_site_keeper_wake_rules()`); those of a duty without a live flow are worked out from the day of the permission.
- `ws_keeper_skip($viewer, $key, $at, $skip, $now)` holds one named wake, or takes that back. `ws_flow_anchor_start()` asks with the time the start was due, so a late tick is held too; a start by an event, a single wake or a person is never the skipped one. No run is written.

## What does a duty cost?
- `ws_keeper_cost($plan, $now)`: runs and tokens a month from its rhythm and figure, what the last 30 days cost, and whether that is over twice the estimate. The site knows no price of a token, so no money is told.

## What does "Copy the duties" carry?
- `ws_keeper_duties_copy()`: names, words, rhythm and the site's Content rules as a part of their own. No right, address, record's number, form or channel. `ws_keeper_duties_paste()` takes those keys alone from any text and allows nothing: the other site's keeper works out its own plan.
- Architect (2026-12-27): the pasted Content rules are offered as a proposal for that site's own and never written over what stands there; whoever may not change that setting sees them as text.

## When does the permission grow old?
- Every 90 days (7 to 365, row `ws_site_keeper_rights_look`; `site_keeper_rights_look.php`) a line in the inbox of every administrator asks for a look (`ws_keeper_rights_look_tell()` in `ws_scheduled_run()`); the report addresses do not get it, as one may belong to somebody who cannot change the permission. `ws_keeper_rights_look()` gives what no run used in these days, in the shape `ws_keeper_narrow()` takes, so "Remove" hands it over. A duty paused all that time goes whole.
- Nothing is taken by itself, and a permission younger than that is not called unused. Outside addresses, servers and wakes are not judged: their use is not counted by duty.
- Its line in the inbox has its own title and leads to the card "Permission", where "Not used in the last 90 days" lists each right with "Remove": `keeper-rights-screen.md`.
- `ws_keeper_rights_looked()` keeps that somebody looked.

## What was tried?
- Sandbox, stand-in provider (confirmed 1, 2026-12-27): a rehearsal that left the page as it was and counted on the person alone; the week's first time equal to the scheduler's; a skipped wake that wrote no run while the next one did.

Tests: `tests/site_keeper_week_test.php`.
Related: docs/memory/workspace/keeper-rights-screen.md, docs/memory/workspace/keeper-rehearsal-screen.md, docs/memory/workspace/keeper-week-screen.md, docs/memory/workspace/site-keeper-duties.md, docs/memory/workspace/site-keeper-permission-kept.md, docs/memory/workspace/assistant-use-what-counts.md
