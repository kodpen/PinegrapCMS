---
name: workspace-board-depth-labels
description: Plan workspace-board-depth: task labels (BD4, BD5): proposed tables, team-wide and channel labels, the eight tones, where a label is made, read, filtered and grouped
---

## What is a label?
- A name with one of the look's eight tones, put on tasks: several a task, at most 10. Either the team's (every channel) or one channel's own. The scope is the owner's open question (`workspace-board-depth-rules.md`); both are built unless he says otherwise.
- Not the `@` tags of `workspace/channel-item-tags.md` and not the "Tagged records" of a task: on screen always "Labels" ("Etiketler").

## Which schema is proposed?
- Table `ws_labels`: `id`, `channel_id` (0 the team's), `name` (40), `tone` VARCHAR(12), `position`, `archived_at`, `created_by`, `created_at`; `KEY idx_channel (channel_id, position)`.
- Table `ws_task_labels`: `task_id`, `label_id`, `PRIMARY KEY (task_id, label_id)`, `KEY idx_label (label_id)`.
- Limits as constants: 50 team labels, 30 a channel. An archived label stays on its tasks and leaves the pickers.

## What does BD4 change?
- The upgrade step; a module `includes/workspace/labels.php`: reads, `ws_task_labels_map()` reading a page's labels in one query (as `ws_task_links_map()`), set and check functions through `ws_task_update_check()`.
- `labels` on `ws_task_brief()` and `ws_task_detail()`; routes to list, make, change and archive labels and to set a task's labels (`dry_run`); MCP tools; `workspace.task.labels_changed` with `channel_id` and its parity line.
- Who may: a team label is made and changed by who manages the team's settings, a channel's by who may change the channel's settings; whoever may change a task sets its labels.
- One screen part: the label list in Team settings (`workspace/workspace-team-settings.md`), rows with name, tone, archive.

## What does BD5 change? (two PRs: task screens, then the rest)
- First PR: the task drawer's value row "Labels" with a picker (search, tick, "Make a label “name”" for who may); label chips on the board card, List view and the channel's task card; "Filter" gets "Label" on the Board tab and My Tasks; a fourth grouping "By label" in `ws_channel_board_groupings()`: a column a label, "No label" last, a task with two labels in both, a drop adds the column's label and takes the one it came from.
- Second PR: `/task` and a checklist item made into a task read `#name` as a label (`ws_command_parse_task()`), only a label that exists; My Tasks' row, the Planning Board and the calendar show the tones as dots, three at most; Flows: a condition "the task's label is", a label field on the "Task" and "Open a task without waiting" boxes; channel templates carry the channel's labels and each task's; the channel export names them.

## What is left alone?
- No label on messages, notes or workflow table rows: a table has its own List and Status columns.
- No saved filter of labels (`workflow/decisions-made-product-93.md`).
