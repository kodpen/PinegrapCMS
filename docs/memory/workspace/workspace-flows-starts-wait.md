---
name: workspace-flows-starts-wait
description: Joins over a flow's 60 starts an hour wait in ws_scheduled_queue and start in the next hours, in order; what still stops, a paused or deleted flow, how many wait (#19150)
module: events
---

## What went wrong?
- 639 contacts imported into a group started a flow 60 times; `ws_events_start()` dropped the other 579 for good (`WS_SCHEDULED_CHAIN_HOURLY`, a brake meant for chains).

## What happens to a join over the limit?
- Architect (2026-12-24): it waits and starts in the next hours, in the order the people joined; nothing is dropped; the flow's runs say how many wait; the brake keeps stopping a chain (a run started by another run).
- Joins are a contact put into a contact group (`contact_group.joined`) and a person who joined a channel (`ws_scheduled_joined()`), at the head of a chain. The shop's seven e-mail starts wait the same way (`ws_starts_event_waits()`, [[workspace-flows-mail-starts]]).
- All are queued. The limit is asked as a row is taken (`ws_scheduled_queue_take()` → `ws_starts_turn()`), with the row already `taken`, so two runs at once do not both use the last start.

## Which limits make it wait?
- 60 starts of the action an hour (rows taken), and for a flow its 60 runs an hour (by hand too) and a role-3 owner's 20 over all their flows: until the start that fills the limit is an hour old (`ws_starts_wait_until()`).
- 500 open runs: looked at again every 10 minutes (`WS_STARTS_LOOK`).

## How does the order stay?
- The queue is read by `due_at`, then `id`. `ws_starts_put_off()` moves all waiting joins of the action to the same `due_at`; a new join gets the last waiting one's (`ws_starts_due_at()`), never an earlier one. A join whose action is busy puts all off by 30 seconds.

## What still starts nothing?
- A join a run made (`_depth` above 0, or `ws_event_depth()` in a channel join) once the action has 60 starts queued in the hour; every other event over 60 an hour (an order, a form, a table row); an action's own chain (`ws_scheduled_start()`).

## What does the owner hear?
- `ws_events_flow_missed()`, once a day a sentence: `waits` (they wait, in order), `open` (500 runs open), `chain` (what another flow set off started nothing), `hourly` (another event), `right`.

## And a flow that is paused, changed or deleted meanwhile?
- Paused, or its owner's account disabled: the joins stay and start once it runs again, at most 10 minutes later.
- Architect (2026-12-24): a pause keeps those that wait.
- Deleted or cancelled: all its waiting joins are let go at once.
- Published again for another group or another start: a join it no longer starts on is let go (`ws_starts_still_meant()`).

## And somebody who left meanwhile?
- Asked when their turn has come (`ws_starts_there_sql()`): a contact who left the group or was deleted, a person who left the channel, starts nothing, uses no start of the hour and leaves no run. One who left and came back during a pause starts.

## Where does it say how many wait?
- Flow runs on the flow's canvas, over the list: "Waiting to start: 240. …" (`runsSide()`), for whoever may edit the flow. The number is `starts_waiting` of `ws_flow_detail()` (`ws_flow_starts_waiting()`, null for a flow that starts on no join), read again with the list (`loadStartsWaiting()`).

Tests: `tests/workspace_flow_starts_wait_test.php`, `tests/workspace_flows_canvas_test.php`. On a sandbox: move `created_at`, `taken_at`, `due_at` of the queue and `started_at` of the runs back an hour instead of waiting.

Related: docs/memory/workspace/workspace-flows-anchors.md, docs/memory/workspace/contact-group-joined-event.md, docs/memory/workspace/workspace-flows-no-order-start.md
