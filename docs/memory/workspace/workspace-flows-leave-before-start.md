---
name: workspace-flows-leave-before-start
description: A leave event that comes while a flow's start still waits in the queue: the run is written and leaves at once (ws_flow_leave_before_start(), #17824); which starts have the gap
---

## What went wrong?
- An event's start waits in `ws_scheduled_queue`, so one cron run may take the start's event and the leave event before the run exists. `ws_flow_leave()` found no open run, the run then started and the customer got the reminder although what the rule waits for had happened (#17824).

## What happens now?
- `ws_flow_anchor_start()` asks `ws_flow_leave_before_start()` once the run is written and before a box of it is ready: an event taken from then on finds the run itself, and no box can be claimed meanwhile.
- It reads `ws_events_in` rows with a higher id than the event that started the run (the number in `_event` of the start's payload), only of the events the version's rules name, taken or not, at most 1000 (`WS_FLOW_LEAVE_MISSED`), with the contacts of their orders, forms and bookings read together.
- The match is the ordinary one: `ws_flow_leave_rule()` and `ws_flow_leave_subjects()`. Another customer's or record's event, a box's own event (`_depth`) and the starting event itself end nothing.
- The run ends through `ws_flow_run_leave()`; its first boxes are written as skipped with "The run left the flow: ...", so history, figures and the `workspace.flow.run.left` webhook are those of any left run.
- A flow with no leave rule, or a run about nothing, reads nothing.

## Which starts have the gap?
- Only those an event wrote into the queue, an import's events and a converted action's start among them.
- By hand, by web address, on customers who stopped ordering: the run is written at once, no event came between.
- By time, a join, a chain, a table row, a mention: the run is about no record and never leaves.

## What does a converted action's own history show?
- The run as skipped, with the text that it left (#18041): `ws_scheduled_execute()` writes its result after the flow run ended, so it asks `ws_scheduled_flow_run_left()` first. It read as done before.

## Where is it tested?
- `tests/workspace_flow_leave_test.php`. On a sandbox: write both events (`pg_event_record()`), then one `ws_scheduled_run()`.

Related: docs/memory/workspace/workspace-flows-leave.md, docs/memory/workspace/workspace-flows-anchors.md
