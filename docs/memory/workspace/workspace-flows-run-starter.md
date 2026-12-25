---
name: workspace-flows-run-starter
description: Who a flow run says started it (ws_flow_run_starter()): a person, or nobody for one begun on its own; lists, API and webhooks read it, rights read the column
---

## Who does a run say started it?
- `ws_flow_run_starter($run)`: the person who pressed, or 0 when nobody did: an event, a time, a join, a row, a mention, a web address, customers who stopped ordering, another flow's box, another action's chain.
- `started_by` of `ws_api_flow_run_present()` (the runs list, the run's panel, the channel card, the API) and of the webhook body (`ws_flow_run_event_run()`) is that answer. The screen says "Started by X" or, for 0, "Started on its own". `actor_id` stays the flow's owner.
- Before (#21042) both screens named the flow's owner on a run an event had started.

## What does it read?
- The run's kept `context`: `by_hand` (who pressed Run now, on the canvas or on a converted action's card), else `trigger` manual with no `source`: the column `started_by`. Any other trigger: nobody.
- A start key `manual:` (Run now of a run from before `by_hand` was kept) counts as a person's: the column.

## Why is the column not 0?
- `ws_flow_runs.started_by` holds the owner for a run nobody pressed, and rights rest on it: the change box asks the starter too (`workflow/decisions-made-workspace.md`), a task box's rule "creator" gives them the task, `can_cancel` and the reach of an own run ask it. Those read the column, never this answer.

## What does the start box say when a request died before it was written?
- `ws_flow_runs_heal()` writes it: "Started by X." for a person, "Started on its own." for nobody.
