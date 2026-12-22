---
name: workspace-my-tasks-side-count
description: My Tasks keeps the Workspace list's "Tasks" count (due today or before) current: ws_tasks answers tasks_due, sideDue() hands it to PGWsSide.due() after each list and board reading (#12430)
---

## Why does My Tasks pass the count on?
- The Workspace list beside My Tasks is printed with the page (`#ws-side-data`) and gets no sync on this screen; only the channel screen's `ws_sync` renews `tasks_due` (`workspace-menu-tools.md`).
- Symptom before #12430: a task marked done, moved on the Board or saved in its drawer on My Tasks kept counting in the "Tasks" cell's badge until the page was loaded again.

## How does it work?
- `ws_tasks` (`includes/workspace/actions.php`) answers `tasks_due` from `ws_tasks_due_counts($viewer_id, ws_task_reader_today())['due']`, the count `ws_side_payload()` and `ws_sync` use: the reader's own day, as the list's groups. Today's "Today and overdue" card reads the same day (`ws_home()`, `$tasks_day`).
- Before #17573 all of them read the site's day: a person in another time zone saw "Today 1" in the list and no count beside the name.
- `sideDue(data)` in `startTasks()` (`assets/js/workspace.js`) runs after each list and each board reading: it sets `BOOT.tasks_due` and calls `PGWsSide.due(count)`.
- `PGWsSide.due()` (`assets/js/workspace_side.js`) stores the number in the list's data and draws the list again only when it changed.
- Test: `tests/workspace_my_tasks_screen_test.php`.

Related: docs/memory/workspace/workspace-my-tasks-screen.md, docs/memory/workspace/workspace-menu-tools.md
