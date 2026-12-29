---
name: workspace-flows-task-labels
description: Task labels in Flows: the condition rule "The task's label is", the "Labels" field of the Task and "Open a task without waiting" boxes, how each is checked, tried and run
---

## What does the condition "The task's label is" hold?
- Rule `{type: 'task_label', task: '{{trigger.<f>}}' | '{{node.<id>.<f>}}', label: <id>}` (`flow_conditions.php`). Yes when that task carries that label (`ws_flow_condition_label_holds()`), no otherwise.
- The task is a number value of the run (`ws_flow_condition_task_id()`): a skipped box or a value that is no whole number names none. The reference is kept by `ws_flow_condition_ref()`, shared with the value rule; `ws_flow_node_texts()` hands it to the reference check.
- Publish (`ws_flow_condition_problems()`, `ws_flow_condition_label_check()`): task and label required, each its own sentence; a label that no longer exists, or a channel's label the owner cannot read, is "no longer exists"; an archived one is refused by name.
- Run (`ws_flow_condition_run()`) and Try (`ws_flow_box_try()`) use `ws_flow_condition_label_looked()`: a task the owner cannot see (`ws_can_see_task()`) carries no label; a run naming no task leaves on no, its line "the run named no task".
- Non-editors read the rule whole (`ws_flow_condition_masked()` unchanged): a label is not secret.
- Pinegrap AI's rule hint (`ws_flow_ai_rule_shape()` in `flow_draft.php`) names the rule; the label id is chosen on the canvas when the model does not know it.

## How does the "Labels" field of a task box work?
- `config.labels` on kinds `task` and `task_open`: label ids, each once, ten at most (`ws_flow_task_labels_normalize()` in `steps.php`).
- Put on after the task is made: `ws_flow_step_task()` (after the column is placed) for Task; `ws_step_run()` after `ws_scheduled_do()` for task_open, so no scheduled action carries them.
- `ws_flow_task_labels_put()` keeps the ids `ws_labels_offered($owner, task channel)` gives (`ws_flow_task_labels_kept()`, pure), then `ws_task_labels_check()` and `ws_task_labels_write()` with the owner's rights.
- A deleted or archived label, another channel's, or one of a channel the owner no longer reads is left out; the box never fails over a label. A retry that adopts an existing task puts none.

## Where does the canvas get the labels?
- `ws_flow_labels_offered($viewer)` in `ws_flow_js_config()` as `steps.labels`: active labels, the team's then each readable channel's, `{id, name, tone, channel_id}`. A channel label reads "#channel › Name".
- `workspace_flow.js`: `conditionLabelRule()` (selects "Task", placeholder "Choose the task", number values of the start and earlier boxes; "Label", placeholder "Choose a label"), `taskLabelsField()` (a tick list after "Task priority", help "Up to 10. …"); with no label "No labels yet: add them in Site Settings › Team and working hours or on a task." A label no longer offered stays in the box as "#<id>" until taken off.

Related: docs/memory/workspace/workspace-task-labels.md, docs/memory/workspace/workspace-board-places.md, docs/memory/workspace/workspace-flows-condition-task-fields.md
