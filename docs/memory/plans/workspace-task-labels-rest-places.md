---
name: workspace-task-labels-rest-places
description: Plan workspace-task-labels-rest: what each place shows of a task's labels and how it is built (/task, tone dots, templates, export, the customer's history, Flows)
---

## How does `/task` read a label? (the first step)
- `ws_command_parse_task()` keeps each `#name` word; "#42", a number, is no label. A label is put on only when exactly one offered label (`ws_labels_offered()`: the team's, then the channel's) has that name; case, Turkish letters, spaces, dashes, dots and underscores do not count. The word leaves the title.
- A name no label has, or two labels share, stays in the title as written. `/task` never makes a label. Ten at most.
- The live line under the writing box names them ("Will create: … · #Design") and the preview card gets a row "Labels" with the chips. They are written after `ws_task_create()`, through `ws_task_labels_check()`.
- A checklist item made into a task (`ws_checklist_item_task_fields()`, `task_work.php`) reads `#name` the same way. The branch left it out.

## Where are the tone dots? (the first step)
- A dot is a label's tone as a small round mark, three at most, the names in its title and `aria-label`: one helper beside `chips()` in `assets/js/workspace_task_labels.js`. No new pattern: the dot is the one the label picker's tick row draws.
- Planning Board (`ws_board()`): before the title of a task's item. Work Calendar (`ws_calendar()`): on a task's chip before the faces; the coming copies of a series carry none.
- My Tasks' row (`workspace_my_tasks.js`): in the row's head after the title; its card keeps the chips. The branch left it out.
- The labels of a page of tasks are read in one query.

## What do templates, the export and the customer's history get? (the first step)
- A channel template's body carries the channel's own labels (name, tone; 30 at most) and each task's label names (ten at most). "Save as template" takes the active ones. Applying makes the labels the channel lacks, for who may make them, then puts each task's by name. The template screen gets no label field.
- The channel export ends a task's line with "Labels: Design, Legal"; a hidden task names none.
- The customer's history (`includes/workspace/customer_history.php`): a task's line shows the chips after its title, as a task row does.

## What is the Flows condition? (the second step)
- In the Condition box's rule list a rule "The task's label is" with two selects in the row of the existing rules: "Task" (placeholder "Choose the task": the number values of the start and of the boxes before) and "Label" (placeholder "Choose a label"). Help under "Task": "The number of a task a box before this one opened, or of the task that started the flow."
- Yes when that task carries that label. A task the flow's owner cannot see carries none; a run that names no task leaves on no, saying so in the run's line.
- Publish refuses a rule without its task or label, a label that no longer exists and an archived one, each in its own sentence. Pinegrap AI's rule hint (`ws_flow_ai_rule_shape()`) names the rule.

## What is the "Labels" field of a task box? (the second step)
- On "Task" and "Open a task without waiting": a field "Labels", a tick list of the active labels, the team's first, a channel's read "#channel › Name". Help: "Up to 10. A channel's own label goes only on a task in that channel; a label archived since is left out." With no label: "No labels yet: add them in Team settings or on a task."
- Put on after the task is made, with the owner's rights. A label deleted, archived or of another channel is left out: the box never fails over a label. A retry that adopts an existing task puts none.

## What is left alone?
- No label on messages, notes or workflow table rows, and no saved filter of labels (`workflow/decisions-made-product-93.md`).
- A step fixes what it meets on its screens in the same PR (`workflow/screen-step-fixes-what-it-meets.md`).
