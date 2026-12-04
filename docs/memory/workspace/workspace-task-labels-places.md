---
name: workspace-task-labels-places
description: Task labels outside the task screens (BD5 second PR): "#name" in /task, tone dots on Planning Board and calendar, Flows, channel templates, the channel export
---

## How does /task read a label?
- `ws_command_parse_task()` keeps each `#name` word in `typed_labels` and in the title; `ws_command_label_word()` reads it ("#42", a number, is no label; punctuation after it is dropped).
- `ws_command_typed_labels($parsed, $labels)` (pure) puts on a label only when exactly one offered label (`ws_labels_offered()`: the team's, then the channel's) has that name by `ws_command_label_fold()`: case, Turkish letters, spaces, dashes, dots and underscores do not count, so `#customer-request` names "Customer request". That word leaves the title.
- A name no label has, or two labels share, stays in the title as written. `/task` never makes a label. Ten at most, the rest stay in the title.
- `ws_command_task_labels()` resolves them for `/task`, its live line ("Will create: … · #Design") and its preview card (row "Labels", `labels_html`). After `ws_task_create()` and before the card message, `ws_command_task_labels_write()` writes them through `ws_task_labels_check()`.

## Why does a checklist item made into a task not read "#name" yet?
- Its path (`ws_checklist_item_task_fields()`, `task_work.php`) was held by the open BD8 PR (#13172). The parse already gives `typed_labels`; the item path needs `ws_command_task_labels()` and `ws_command_task_labels_write()` after its `ws_task_create()`. Until then "#name" stays in its title.

## Where are the tone dots?
- `ws_label_dots($labels, 3)` (pure): name and tone of the first three, an unknown tone gray. `ws_task_label_dots_map($task_ids)` reads a page in one query.
- Planning Board: `ws_board()` adds `labels` to every cell task in one read after the grid (`ws_plan_grid()` stays without it, as other callers use it). Drawn after the title of `.ws-board-item`, names added to its title.
- Work Calendar: `ws_calendar()` adds `labels` to each task item (the coming copies of a series have none). Drawn in `taskChip()` before the faces.
- `PGWsTaskLabels.dots(labels)` draws `.ws-lb-dots` of `.ws-lb-dot` spans, its title and aria-label the names.
- My Tasks' row: not yet; `workspace_my_tasks.js` was held by BD8 (#13172). Its row needs the `labels` of `ws_tasks` (already sent) and `PGWsTaskLabels.dots()` in `.ws-mt-head`.

## Where is Flows' part?
- `workspace-flows-task-labels.md`: the condition "The task's label is" and the "Labels" field of the task boxes.

## What do channel templates carry?
- The body's `labels`: the channel's own labels (name, tone), 30 at most, each name once (`ws_template_labels_clean()`). Each task's `labels`: names, ten at most (`ws_template_task_labels_clean()`). The team's labels are every channel's already, so only their names travel on the tasks.
- "Save as template" from a channel (`ws_template_from_channel()`): the channel's active labels, each task's active labels by name (`ws_template_task_label_names()`; archived ones left out).
- Applying (`ws_template_apply()`): `ws_template_labels_apply()` makes the labels the channel lacks by name (`ws_template_labels_missing()`; the team's count as had) when the person may make the channel's labels; a refusal (the channel's limit) stops making more. Each task then gets its names matched against the offered labels (`ws_template_label_ids()`), a name no label has left out.
- The template screen (`workspace_templates.js`) has no label field: it keeps `labels` of the body and of each task as it read them.

## What does the channel export write?
- A task's line ends with "Labels: Design, Legal" (`ws_channel_export_task_line()`, the `labels` names from `ws_task_labels_map()` in `ws_channel_export_tasks()`); a hidden task names none.
