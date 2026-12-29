---
name: workspace-flows-run-events-start-left
description: GF5's flow run webhooks: workspace.flow.run.started and .left, where each is announced once and what it carries; waiting.for filled for an assistant's job, an agent and Pinegrap AI
---

## Where is a start announced?
- `ws_flow_run_announce_started($run_id, $node_id, $source_run_id)` (`flow_run_events.php`) in the five functions whose INSERT makes a run: `ws_flow_run_start()` (by hand, API), `ws_flow_anchor_start()` (its start box on its own), `ws_flow_web_start()`, `ws_flow_no_order_start()`, `ws_flow_chain_start()` (another run's start-a-flow box).
- After the counted INSERT and the start box row, before `ws_flow_run_refresh()`: the start goes out ahead of the run's waiting or end event. A start key met twice inserts nothing and tells nothing. A run no longer open when read again is not told.

## What does a start carry?
- The run body of the other run events plus `start` (node_id and kind of its start box, `ws_flow_run_started_box()`; kind '' for a box the version no longer holds) and `source_run_id` (the run whose start-a-flow box began it, null otherwise).

## Where is a leave announced?
- `ws_flow_run_announce_left($run_id, $event)` at the end of `ws_flow_run_leave()` (`flow_leave.php`), after its counted UPDATE to left and the skipped boxes. `ws_flow_leave()` hands it the rule's event; the body adds `left_on`, that event (order.cancelled, …), empty for a run about somebody gone. The owner gets no inbox line, as for a cancel.

## What does waiting.for say for an assistant?
- `ws_flow_run_waiting_for()` reads the wait keys by pattern, staying pure: `assist:<job>` gives `for` assistant and `job_id` (`GET /workspace/assist-jobs/{id}`, GF3), `agent:<request>` gives agent and `request_id`, `ai:<step>` gives ai. Before GF5 these said `''`.
- A table box waiting for its table's owner (`wtable:`) still says `''`.
- Every body now carries `job_id` and `request_id` (null when not about them).

## How is it tested?
- `tests/workspace_flow_run_events_test.php`: each start place in order, the leave in order, the keys, the caller count over `includes/workspace/` (five definitions, seventeen calls). Payload rows: `tests/webhook_event_payloads_test.php`.
