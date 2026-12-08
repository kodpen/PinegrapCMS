---
name: workspace-task-labels-templates
description: Task labels in channel templates (saved, applied, the labels a channel lacks made by name) and in the channel export's task line
---

## What do channel templates carry?
- The body's `labels`: the channel's own labels (name, tone), 30 at most, each name once (`ws_template_labels_clean()`). Each task's `labels`: names, ten at most (`ws_template_task_labels_clean()`). The team's labels are every channel's already, so only their names travel on the tasks. A template from before has none.
- "Save as template" (`ws_template_from_channel()`): the channel's active labels, each task's active labels by name (`ws_template_task_label_names()`; archived ones left out).
- Applying (`ws_template_apply()`), after the columns and task fields: `ws_template_labels_apply()` makes the labels the channel lacks by name (`ws_template_labels_missing()`; the team's count as had) when `ws_label_can_manage()`; a refusal (the channel's limit) stops making more. Each task then gets its names matched against the offered labels (`ws_template_label_ids()`), a name no label has left out.
- The template screen (`workspace_templates.js`) has no label field: it keeps `labels` of the body and of each task as it read them.

## What does the channel export write?
- A task's line ends with "Labels: Design, Legal", after its own fields (`ws_channel_export_task_line()`; the names from `ws_task_labels_map()` in `ws_channel_export_tasks()`); a hidden task names none.

Related: docs/memory/workspace/workspace-task-labels-places.md, docs/memory/workspace/workspace-task-labels.md
