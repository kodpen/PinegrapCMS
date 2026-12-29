---
name: workspace-board-columns-flows
description: Board columns in Flows (start filter "A task comes to a column", the Task boxes' column field), the rule line under an own column, the template screen's "Board columns" card (BD3)
---

## How does a flow start when a task comes to a column?
- BD3's last PR. `ws_events_catalog()` lists `workspace.task.column_changed` ("A task comes to a column") once `ws_channel_stages_ready()`, filter `stage`, channel true; it is in `ws_events_own()`, the flow outputs (`stage_id`, `stage_name`, `previous_stage_id`, `previous_stage_name`) and the quick setup's Workspace group.
- The filter keeps the column's id in the rule's `status`, as a contact group's id is kept; `ws_events_filter_value()` reads the payload's `stage_id`. `ws_scheduled_rule_input()` refuses a column that is not on the board of the chosen channel ("That column is not on the board of the channel chosen."); empty means any column.
- The values are each channel's: `ws_events_js_config()` gives `stages` (channel id => [id, name, status], `ws_events_channel_stages()`) and marks the event `per_channel`. The event box draws the channel first, then "Column it comes to"; a channel with no own columns says any column counts. A changed channel clears the column.
- The event is sent by `ws_task_stage_announce()` for every move to another column, a move inside one status included; a status set elsewhere lands in the status's first column and announces it too.

## Which column does a Task box open its task in?
- "Task" and "Open a task without waiting" keep `stage_id` (0: the first "To do" column). The field "Column" lists the open columns (To do, In progress, Waiting) of the channel: the flow's home for "Task", the box's channel for the other; it shows only on a board with own columns.
- At run time `ws_task_stage_new_fields()` gives the column's status, and `stage_id` goes to `ws_task_create()`, which writes it before `workspace.task.created` is told, so the event names the column; a scheduled action and a template do the same (#23480). A column gone since, or a Done or Cancelled one, opens the task in the first "To do" column (`ws_channel_stage_for_new_task()`).

## Where does a column's rule line stand?
- `ws_board_rule_events()` includes `workspace.task.column_changed`; `ws_board_rule_start()` gives `stage`, `ws_board_rule_column()` turns it into `stage:<id>`, the own column's key on the board. A flow waiting for any column has no line. `ws_board_rule_when()` says "When a task comes to the column “Review”".
- A status's rule still stands under its status's first column (`rule_key`); `ruleLines()` in workspace_board_channel.js adds the lines keyed by the column's own key.

## What does the template screen show?
- `workspace_template.php` draws a "Board columns" card above Tasks when the body's columns hold together (`ws_template_columns_rows()`): each a `.ws-stage-chip` with its tone's dot, then the status where the name does not say it and "at most n tasks". Not edited there; a board's columns are changed on the board.

Related: docs/memory/workspace/workspace-board-columns-api.md, docs/memory/workspace/workspace-channel-board-rules.md, docs/memory/workspace/workspace-board-columns.md
