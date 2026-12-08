---
name: workspace-task-labels-places
description: Task labels outside the task screens: "#name" in /task and in a checklist item made into a task, tone dots on My Tasks, Planning Board and Work Calendar, the customer's history
---

## How does /task read a label?
- `ws_command_parse_task()` keeps each `#name` word in `typed_labels` and in the title; `ws_command_label_word()` reads it ("#42", a number, is no label; punctuation after it is dropped).
- `ws_command_typed_labels($parsed, $labels)` (pure) puts on a label only when exactly one offered label (`ws_labels_offered()`: the team's, then the channel's) has that name by `ws_command_label_fold()`: case, Turkish letters, spaces, dashes, dots and underscores do not count, so `#customer-request` names "Customer request". That word leaves the title.
- A name no label has, or two labels share, stays in the title as written. `/task` never makes a label. Ten at most; the rest stay in the title.
- `ws_command_task_labels()` resolves them for `/task`, its live line ("Will create: … · #Design") and its preview card (row "Labels", `labels_html`). After `ws_task_create()` and before the card message, `ws_command_task_labels_write()` writes them through `ws_task_labels_check()`.

## Does a checklist item made into a task read "#name"?
- Yes, both kinds: an item of a message's checklist (`ws_checklist_item_task_check()` in `task_work.php`, also the API's `ws_api_messages_item_task()`) and an item of a task's own checklist made a sub-task (`ws_subtask_check()` in `subtasks.php`).
- Each check runs `ws_command_task_labels()` on `ws_checklist_item_task_fields()` (which stays pure) and returns `parsed`; the maker writes them with `ws_command_task_labels_write()` after `ws_task_create()`. The description keeps the item as written, `#name` included, as that ties the task to its item.

## Where are the tone dots?
- `ws_label_dots($labels, 3)` (pure): name and tone of the first three, an unknown tone gray. `ws_task_label_dots_map($task_ids)` reads a page in one query.
- `PGWsTaskLabels.dots(labels)` (`workspace_task_labels.js`) draws `.ws-lb-dots` (inline-flex in `backend.src.css`, no utility class, so a stylesheet rule can hide it) of `.ws-lb-dot` spans, its title and `aria-label` the names; null without labels.
- Planning Board: `ws_board()` adds `labels` to every cell task in one read after the grid (`ws_plan_grid()` stays without it, as other callers use it). Drawn before the title of `.ws-board-item` (the cell cuts the title), the names added to its hover title.
- Work Calendar: `ws_calendar()` adds `labels` to each task item (the coming copies of a series have none). Drawn on the task chip before the faces; a phone's day cell hides them with the faces.
- My Tasks' row (`workspace_my_tasks.js`): in `.ws-mt-head` right after the title, from the `labels` `ws_task_brief()` already sends. On a phone the title takes the whole first line and the dots open the second.

## What does the customer's history show?
- A task's line carries `labels` (name, tone: `ws_customer_history_task_labels()`, pure), read for the page in one `ws_task_labels_map()`. `workspace_customer.js` draws them with `PGWsTaskLabels.chips(labels, 3)` under the title: beside it they left the narrow customer card no room for the title, and the date ran off at 390 px. The API's history entry does not carry them.

## What do channel templates and the export carry?
- `workspace-task-labels-templates.md`.

Related: docs/memory/workspace/workspace-task-labels.md, docs/memory/workspace/workspace-task-labels-screens.md, docs/memory/workspace/workspace-board-places.md
