---
name: workspace-flows-task-labels
description: Task labels in Flows (BD5 second PR): the condition rule "The task's label is", the "Labels" field of the Task and "Open a task without waiting" boxes, how each is checked and run
---

## What does the condition "The task's label is" hold?
- Rule `{type: 'task_label', task: '{{trigger.<f>}}' | '{{node.<id>.<f>}}', label: <id>}` in `flow_conditions.php`. Yes when that task carries that label (`ws_flow_condition_label_holds()`), no otherwise.
- The task is a number value of the run, read as the value rule reads one (`ws_flow_condition_task_id()`); the reference is checked by `ws_flow_condition_ref()`, shared with the value rule, and passed to the reference check by `ws_flow_node_texts()`.
- Check (`ws_flow_condition_label_check()`): task and label required; the label must exist, a channel label the owner cannot read counts as missing, an archived one is refused.
- Run and Try use `ws_flow_condition_label_looked()`: a task the owner cannot see (`ws_can_see_task()`) carries no label; no task named leaves on no with "the run named no task".
- Non-editors read the rule whole (`ws_flow_condition_masked()` is unchanged): a label is not secret.
- Pinegrap AI's rule hint (`ws_flow_ai_rule_shape()`) does not name the rule yet.

## How does the "Labels" field of a task box work?
- `config.labels` on kinds `task` and `task_open`: label ids, each once, ten at most (`ws_flow_task_labels_normalize()`).
- After the task is made (`ws_flow_step_task()` for Task; `ws_step_run()` after `ws_scheduled_do()` for task_open, so no scheduled action carries them), `ws_flow_task_labels_put()` keeps the ids `ws_labels_offered($owner, task channel)` gives (`ws_flow_task_labels_kept()`), then `ws_task_labels_check()` and `ws_task_labels_write()` with the owner's rights.
- A deleted or archived label, another channel's, or one of a channel the owner no longer reads is left out; the box never fails over a label. A retry that adopts an existing task puts none.

## Where does the canvas get the labels?
- `ws_flow_labels_offered($viewer)` in `ws_flow_js_config()` as `steps.labels`: active labels, the team's then each readable channel's, `{id, name, tone, channel_id}`. A channel label reads "#channel › Name".
- `workspace_flow.js`: `conditionLabelRule()` (Task picker of number values, Label select), `taskLabelsField()` (tick list with the help "Up to 10. …"), "No labels yet: add them in Team settings or on a task." when there are none.
