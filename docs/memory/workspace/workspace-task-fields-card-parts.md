---
name: workspace-task-fields-card-parts
description: field_line, the parts of a task's fields "On the card" on every read of a task (boards, lists, message card, API): its shape, how many tasks are read at once, where it is left out
---

## What is `field_line`?
- One part a field its channel marks "On the card" that holds a value on the task, in the order of the window "Task fields", with no limit. An empty value and an unticked checkbox give none. Built by `ws_task_field_card_parts()` (`includes/workspace/task_fields.php`, pure).
- A part: `name`, `text` (the value as the site writes it, whole), `tone` (a status choice's), `status`, `tick`, `type`, `user_id` (0 but for a person) and `person` (id, name, avatar, avatar_kind, the face's `initials` and `tone`, `gone` when they left; null for the other types), so a badge draws the face without another read.

## Who carries it?
- `ws_task_brief()`, so every list, My Tasks, both boards' cards (`ws_channel_board_task_card()` takes it from the brief), a record's tasks and the task card message (`ws_task_card_html()`).
- The API's `WorkspaceTask` and the board read's cards, through `ws_api_task_field_line()`: the same parts without `person`, `user_id` null but for a person.
- Not the shared board page: `ws_share_link_board_card()` is a whitelist and never shows a field's value (owner 2026-12-06).

## How is it read for many tasks?
- `ws_task_field_lines($tasks)` takes tasks of mixed channels, rows or briefs: a channel's fields and all the people are read once.
- A list hands it to the brief: `ws_tasks_with_field_lines($rows)` sets `_ws_field_line` on each row, empty for a task without one, and `ws_task_brief()` reads only a row that has no such key.
- `ws_tasks_with_parts($rows)` (`tasks.php`) hands in all the brief reads beside the row: time, open blockers, proposals, labels, files, parents and the fields. `ws_tasks_list()` and a record's window (`ws_record_refs()`) use it; a new reader that makes briefs in a loop calls it first. Before, the record's window read six times a task and showed no files count.
- The API's lists read it in `ws_api_tasks_known()` (`field_lines`).
- A page of messages (`ws_message_payloads()`) and `ws_sync`'s changed cards draw theirs with `ws_task_cards()`, which reads them with the other parts.

## Why?
- Owner (2026-12-23, `workflow/decisions-made-workspace-91.md`): every marked field shows wherever the task is a card or a row. Before, only the channel's Board had the parts, two at most, while the window offered "On the card" from My Tasks too (PR #19473).

## Where is it tested?
- `tests/workspace_task_fields_test.php`: twelve parts, mixed channels with the reads counted, a deleted field, the shared board.

## Where do a task's fields not show?
- On the shared board page, the Timeline, the Planning Board, the calendar, Today and `/task`: no room. A value is not changed on the card itself, and a board is not sorted or grouped by a field.
- My Tasks has no filter by a field: its tasks come from many channels. A task with no channel has no fields; its page gets the "Fields" part once it is moved to a channel.

Related: docs/memory/workspace/workspace-task-fields.md, docs/memory/workspace/workspace-task-fields-screens.md, docs/memory/workspace/workspace-board-share-link.md
