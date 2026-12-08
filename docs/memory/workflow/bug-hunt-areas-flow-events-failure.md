---
name: bug-hunt-areas-flow-events-failure
description: Bug hunt of 2026-12-08 on the flow webhooks (run finished/failed, flow.changed) and the empty-value failure reason: what was read, the two faults fixed, what was left and why
---

## What was read?
- `includes/workspace/flow_run_events.php`, `flow_change_events.php`, `flow_failure_reason.php` and their tests; `flows.php`, `flow_runs.php`, `steps.php` (`ws_step_run()`), `flow_run_chain_notice.php`, `flow_run_cards.php` for the callers.
- Read clean: the end, cancel, wait, start and leave announces (each after its counted write, the run read again), the result box choice (first failed box, same order as the bell and the card), waiting.for keys, the flow.changed body and words rule, the empty-value test against the fill (`ws_step_value_of()`), the stored list kept out of outputs.

## What was fixed?
- A "Change a record" box whose record is named by a value (`{{node.row.id}}`) that came empty failed with "The value that names the record to change gave no record number" and named neither the value nor its box: that refusal settles before the box runs, where the list was never built. Now `ws_flow_failure_data()` builds it for both places.
- The `result` of a failed run's webhook (`workspace.flow.run.failed`, public channels) and the `sentence` a flow starting on that failure reads left out "The value … from the box … was empty.", which the API's run answer gives for the same box. Now `ws_flow_run_event_text()` adds it, as a reader without edit reads it.
- Tests: `workspace_flow_failure_reason_test.php` (data, change id path), `workspace_flow_run_events_test.php` (box result).

## What was left, and why?
- `ws_flow_publish()` announces `published` after an UPDATE it does not count (`status <> 'binned'`): a flow deleted between the check and the write is told as published with status binned. A narrow race in `flows.php`, read only for this hunt.
- `pg_profile_flow_switch_chain()` (`fn/campaign_profile_switch.php`) deletes the flow it saved when the publish fails, after `made` went out, and tells no `deleted`. Outside the area.
- A webhook box whose address value came empty keeps no list: an address refusal is another reason by the failure-reason rule (`workspace-flows-failure-reason.md`).
