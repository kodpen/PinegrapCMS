---
name: bug-hunt-areas-workspace-notice-counts
description: The bug hunt of the Workspace's notification places (2026-12-01): the menu's Workspace count that did not fall or lost its direct messages, what was read clean, the discussion question and its answer
---

## Which area was hunted?
- The places of the Workspace's notifications (`workspace/workspace-notice-places.md`): the channel and discussion rows' counts, the tools dock cells (Tasks, Notes, Flows, Data, the two calendars), the menu's Workspace count, `ws_notice_records()`, My Tasks' group "With a notification", the unread dots, and the fall of every count when a record is opened.
- Read: `includes/workspace/notice_places.php`, the readers in `actions.php` (`ws_task_get`, `ws_tasks`, `ws_notes`, `ws_note_get`, `ws_flow_list`, `ws_flow_get`, the calendars), `workspace_wtables.php`, `ws_channel_notices_read()`, `setCellNotices()` and `PGWsSide.notices()` in `workspace_side.js`, `workspace_my_tasks.js`, the Flows list, the bell's answers.

## What did the hunt's PR fix?
- On workspace.php (the channel screen keeps the list's data), opening a task, a note or a flow lowered its cell but not the menu's Workspace count: the list's draw repainted it from the channel screen's old sum, and a second record lowered that old sum. The sum now goes back through the channel screen's `notices` hook (`tests/workspace_side_cell_notices_test.php`).
- On a panel page whose Workspace list was never loaded, a bell read or delete, or a screen's read, painted the menu row with the notifications alone: its unread direct messages and chat conversations went from it until a reload. The bell's answers carry `menu_notices` and `ws_notice_menu_count()` gives the row's whole count (`ws_notice_row_rest()`: direct messages and chat, as `fn/output.php` adds them).

## What was read clean?
- The list's sum and `ws_notice_count()` place the same lines: the same kinds (`ws_notice_tool_kinds()`), one record per task, note or flow, the same joins.
- Opening a task (every way goes through `ws_task_get`), a note (`seen`), a flow (`ws_flow_get`, API too) reads its lines; the Notes, Flows, Data and calendar screens read the lines that name no record on their first load, never on a poll.
- My Tasks' group: its number equals the Tasks cell, it leaves with its last row, every dot of an opened task goes (list and Board).
- On the sandbox, two staff accounts, 1,440 and 390 px, light and dark: the counts, the group and the dots fall together without a reload; no visual fault met.

## What became of the open question?
- A discussion's line counted on its parent channel's row when "My discussions" did not list it, yet opening the parent read only the parent's lines: the count went on opening and came back with the next sync. The architect decided (agent channel message 272): such a discussion gets its own row while the notice stands (`workspace/workspace-notice-places.md`).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-notifications-bell.md, docs/memory/workspace/workspace-notice-places.md
