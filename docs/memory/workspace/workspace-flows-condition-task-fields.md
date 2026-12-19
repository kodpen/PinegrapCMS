---
name: workspace-flows-condition-task-fields
description: A condition box on a channel's own task field: the start that names a channel, {{trigger.task_field_<id>}}, compared as a workflow table column, checked on publish, a deleted field and a moved task
---

## When does a flow offer task fields?
- When its start box is "When something happens" on a task's event (`workspace.task.*`) narrowed to one channel (`channel_id` > 0): `ws_flow_task_field_channel()`. Any channel, another event or another start: none.
- The start then gives each field of that channel as `{{trigger.task_field_<id>}}` (`ws_flow_task_field_outputs()`, added in `ws_flow_trigger_outputs()`): label the field's name, number and money typed number, the rest text. The reference check (`ws_flow_reference_problems()`) reads them there, so a field deleted since makes a published box `bad_reference`.
- Every value picker offers them, not only the condition's; a text box fills them as text.

## What does the canvas draw?
- The condition's "Value" select lists the start's own values, then an optgroup "Task fields" with the channel's fields in the "Task fields" window's order (`taskFieldValues()`, `conditionValueRule()` in workspace_flow.js). The fields come from `steps.task_fields` of `ws_flow_js_config()` (`ws_flow_task_field_lists()`: channels the person reads, by channel id).
- While the start waits for a task's event the select's help reads "Listed when the flow's start names a channel."
- Comparisons: the field type's of `ws_wtable_where_type_operators()` that a value rule keeps (`valueOps()`); `starts` and `not_contains` are not offered.
- The value as a workflow table condition keeps it (`conditionFieldValue()`): status and checkbox from `whereValueField()`, else typed and kept by `whereKept()`: money typed the site's way in minor units (Turkish `10.000` → `1000000`), a number as a machine figure, a date as written.

## How is it checked and compared?
- Publish: `ws_flow_publish_check()` calls `ws_flow_condition_task_field_fault()` after `ws_flow_condition_check()`: `ws_wtable_where_value_fault()` against the field as a column (`ws_task_field_column()`), worded by `ws_wtable_where_fault_text()`. `ws_flow_condition_number_missing()` skips a task field, so a date compared by size is no "not a number".
- Run and trial (#16728): `ws_flow_condition_task_field_fault()` again first; a field whose type or status options changed since publishing fails the box with that sentence, not a silent no.
- Run: `ws_step_trigger_values_for()` reads the task of the event (`ws_events_record_of()`, only where the owner sees it) and `ws_task_field_values()`; `ws_step_task_field_values()` gives each as text (money minor units, checkbox '1'/'0', status key, person id).
- `ws_flow_condition_value_holds()` finds the field by the graph's start (`ws_flow_condition_task_field()`) and compares with `ws_wtable_where_holds()` (`ws_flow_condition_field_holds()`); the sentence shows values by `ws_task_field_value_text()` (status label, money with currency).

## Deleted field, moved task?
- As `ws_task_field_values()` reads them: only the fields of the channel the task stands in now count, so a moved task's old values and a deleted field's are empty. A deleted field has no column: compared as an empty text ("is empty" holds, "is" does not).

## Tests
- `tests/workspace_flow_task_fields_test.php`; canvas `test_workspace_flows_canvas_condition_task_field`.

Related: docs/memory/workspace/workspace-task-fields.md, docs/memory/workspace/workspace-flows-condition-values.md, docs/memory/workspace/workflow-tables-conditions.md
