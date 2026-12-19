---
name: workspace-flows-condition-hunt
description: Bug hunt of the flow condition box (flow_conditions.php, #16728): what was read, what was fixed, what is left open
---

## What was read?
- `includes/workspace/flow_conditions.php` whole (normalize, problems, check, label check, value holds, sized, number missing, settlement, masked, run, field holds/fault/text); the shared `ws_scheduled_rules_hold()`, `ws_scheduled_compare()`, `ws_scheduled_rule_input()` (count, hours), the `condition` case of the runner and of `ws_flow_box_try()`.
- Tests: `tests/workspace_flow_conditions_test.php`, `tests/workspace_flow_conditions_hunt_test.php` (this hunt's).

## What was fixed?
- "Is" / "is not" on a number compared texts: run value `1500` never matched Turkish `1.500` (how the canvas keeps a typed number) nor `1500.00` matched `1500`. Now `ws_flow_condition_same_number()` also compares them as numbers; a leading zero (`007`) stays text.
- A count's number (canvas keeps it as typed) went to `ws_scheduled_rule_input()`, which only turns a comma into a dot: Turkish `1.500` read 1.5 (money 150 minor units). `ws_flow_condition_count_number()` reads it the site's way first. Stored Turkish flows with a dotted thousand now read as typed.
- A task field whose type or status options changed after publishing made the box leave on no with no word; the run and the trial now fail it with `ws_flow_condition_task_field_fault()`'s sentence.
- A run value past a float (`1e999`) read as '' and held "less than 5"; it is now no number.

## What read clean?
- Hours / weekdays / workday: `date()` under the site's time zone (`init.php` sets it); hours start in, end out, past midnight allowed; Monday is 1.
- Owner: staff and builder checked at each run in the runner; the label's channel checked each run (a lost one reads "no longer exists"); a task the owner cannot see carries no label.
- Masking: record id and value, count and run value emptied; a task label rule read whole is decided (`workspace-flows-condition-box.md`).
- Run values are scalars only (`ws_step_node_values()`, `ws_step_trigger_values()`), so no list reaches the compare.

## What is left open?
- A deleted task field compares as empty text ("is empty" holds): written as behaviour in `workspace-flows-condition-task-fields.md`, not changed.
- The scheduled form's own count number (outside flows) still turns a comma into a dot only.
