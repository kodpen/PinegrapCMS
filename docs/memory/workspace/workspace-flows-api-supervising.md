---
name: workspace-flows-api-supervising
description: Supervising flows over the API: last_run, next_run, changed on WorkspaceFlow; GET /workspace/flow-runs across flows; the flow read mark from the team devices session only
---

## What does a flow tell a supervisor?
- `WorkspaceFlow` (list and single read, and every write that answers a flow) carries three fields from `ws_api_flows_supervision()`, a few reads for the whole list:
- `last_run`: the newest run as `WorkspaceFlowRun` without steps, from the panel's `ws_flow_last_runs()`; null when the flow has none or the caller does not reach the newest (no older one is shown, as the panel's flag). Claude's key also passes `ws_api_flow_run_reachable()`.
- `next_run`: when a live flow that starts at a time runs next (`ws_flows_next_runs()`, the anchor's `next_run_at`); null otherwise.
- `changed`: the draft differs from the live version (`ws_flow_draft_changed()`, shared with the flow screen's `changed`); always true before the first publish; null for a caller without edit access.

## How are the runs of every flow listed?
- `GET /workspace/flow-runs` (`workspace.flow_runs.all`, read tool): the runs of every flow `GET /workspace/flows` lists for the caller, newest first, `status` (open or a run status), cursor and limit as the per-flow list.
- `ws_flow_runs_across()` in `flow_runs.php` reads `flow_id IN (…)`; it and `ws_flow_runs_list()` share `ws_flow_runs_status_where()` and `ws_flow_runs_scan()` (at most `WS_FLOW_LIST_SCAN` passed-over runs a page). Each run is read with its own flow's `ws_flow_run_access()`.
- A run of a flow the list leaves out (binned, another person's paused flow not shared) is not listed; `GET /workspace/flow-runs/{id}` still reads one the caller started.

## Who marks a flow's finished-run lines read?
- `GET /workspace/flows/{id}` marks the person's `flow_finished` bell lines read (`ws_notice_flow_read()`) only from their team devices session (`ws_api_device_writes_as_person()`), as opening the flow on the screen does. Before, every caller but an assistant did, so an integration's key or an OAuth connection reading a flow cleared the person's bell.

## How is it tested?
- `tests/workspace_api_flow_supervising_test.php`; the Claude reach of the new handlers in `tests/workspace_api_test.php`; the route count with the Workspace off in `tests/automation_flows_api_test.php` (`automation-flows-api.md`).
