---
name: my-tasks-hunt
description: Second bug hunt of My Tasks (2026-12-22, PR #17573) - list, Board, add line, noticed tasks, count beside the name: eight faults fixed, what read clean, what was left
---

## What was fixed?
- The list stopped at 200 tasks and "Label" was picked out of those 200, both under a view count that said more (`workspace-tasks-view-counts.md`).
- The count beside the name and Today's card read the site's day, the list the reader's (`workspace-my-tasks-side-count.md`).
- The add line ran two quick titles together and lost a refused one (`workspace-my-tasks-add-line.md`).
- Opening a Board card took its column chip's dot; keyboard focus left the group "With a notification"; on a phone that group stood off the list's line, with small circles (`workspace-my-tasks-noticed.md`).
- A refused Mark done left the row standing; now it toasts and reads the list again.
- Tests: `tests/workspace_my_tasks_views_hunt_test.php`.

## What read clean?
- `load()`'s serial for a late answer, List and Board; the date groups across a week's end and in a zone ahead of the site; the views' counts against the list's filters; `ws_can_see_task()` on every row, noticed ones included; a deleted task's notification lines.
- The Board: a card moved by keyboard says its column and keeps the focus; a refused move reads the board again; Cancelled only outside "Open tasks".
- No sideways scroll or script error at 1,440 and 390 px, light and dark: nothing at all, one row of each kind, a title with one very long word.

## What was left?
- Both sit in `workspace.js`, held by #17529 that day: a task that fails to open still loses its unread dot until the next read (`read()` runs before `ws_task_get` answers), and over the Board a noticed row does not name its agent channel (only the List sets `agent_channel_name`).
- Past 500 tasks the list still ends without saying so.
- Not walked: a repeating task completed, a guest's task and a changed Workspace role on a running instance.

Related: docs/memory/workspace/workspace-my-tasks-screen.md, docs/memory/workspace/workspace-my-tasks-board.md, docs/memory/workspace/workspace-my-tasks-noticed.md
