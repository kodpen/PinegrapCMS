---
name: site-keeper-wakes
description: The Site keeper's wakes (site_keeper_wakes.php): a duty's second and third wake as hidden scheduled actions, the one start by event kept, the alert when it falls silent, when its mails go
module: site_keeper_number, ops_alerts
---

## How does a duty wake at each of its allowed times and events?
- A flow has one start box and one hidden row of `ws_scheduled_actions`. Architect (2026-12-27): each further wake of the permission is one more hidden row of the same flow, for the keeper's flows alone. The engine does the rest: the time, the event, one claim, a missed wake run once, 60 starts an hour.
- `ws_site_keeper_wakes_sync()` writes them at the end of `ws_site_keeper_duties_sync()`, laid against the duty's `wakes`, not against the flow, as a narrowed permission may take a wake and leave the flow. An unchanged wake keeps its row, its time and the day it counts from; the row of one that is gone is used again.
- The start box's row is the lowest id of the flow: a publish rewrites that one (`ws_flow_anchor()`). A pause and an end reach every row (`ws_flow_anchor_set_status()`), also a second wake whose duty could not be written.
- No list or count shows one: they are `hidden`.

## What does a run know of its start?
- The run's key is the engine's: `at:<row>:<due>` or `event:…`, the second row's too.
- An event may start a flow whose start box is "At a time". `ws_flow_anchor_started_by()` then writes `event` as the context's `trigger`, or the run would not be told its record and the event's words would count as the team's.

## What happens to an event while the duty may not run?
- Thirty orders in an hour are not thirty runs: `ws_scheduled_queue_take()` asks `ws_site_keeper_start_until()` before a run is written, keeps the first start of the duty and drops the others. The run that comes reads all that changed since the last.
- Kept five minutes on while a run works (`ws_site_keeper_works()`: a queued or running job; one that only waits for a person's decision holds nothing, or an unanswered proposal would silence the duty); until midnight when the share of the day is spent; an hour on where nobody knows when the allowance comes back.
- A wake at a time is not kept: its next time comes by itself.
- Paused, a duty hears no event and its kept start is dropped.

## When is the keeper silent?
- `ws_site_keeper_silent()`, asked by the operations alerts every ten minutes: a due time of a live duty that made no job until two more of its times passed, six hours at least. Its own times are counted, so a weekend, a short month or a clock change is no silence.
- Not silent: a job made or ended since, a job at work, a run that began within the hour, a start skipped with a reason (the share is spent), a duty published or resumed since. A start that failed is no sign of life.
- The alert `site_keeper_silent` names up to three duties, once a day; its bell row is the administrators' alone.
- The general job itself stopped is another alert (`cron_stalled`).

## When do the summary and the trial week's mail go?
- `job.php`, part `site_keeper`: `ws_site_keeper_look()`, every ten minutes at most, claimed in the row `ws_site_keeper_look` of `config_text`. A site with no keeper at work pays one small read (`pg_site_keeper_works()`).

Tests: `tests/site_keeper_wakes_test.php`.
Related: docs/memory/workspace/site-keeper-news.md (a wake with no news), docs/memory/workspace/site-keeper-duties.md, docs/memory/workspace/site-keeper-actor.md, docs/memory/workspace/workspace-flows-anchors.md, docs/memory/platform/ops-alerts.md
