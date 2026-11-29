---
name: bug-hunt-areas-screen-workspace-tasks
description: Hunt of the screen area screen-workspace-tasks (bug-hunt-areas-11, 2026-11-29, PR #12430): My Tasks on a sandbox at 1,440 and 390 px, light and dark; what it fixed, what read clean, issue #12436
---

## What was the area?
- `screen-workspace-tasks` of `bug-hunt-areas-11.md`: My Tasks (List and Board, the add line, the date groups, every view, the New task drawer, a task's drawer, the row menu). Opened on a sandbox at 1,440 and 390 px, light and dark, with 36 tasks: overdue, today, later, no date, done, cancelled, a 170-character title, a long URL with no space, two people, a checklist.

## What did it fix? (PR #12430)
- After Mark done, a Board move or a save on My Tasks, the Workspace list's "Tasks" count (due today or before) kept the old number until the page was loaded again. The list is printed with the page and gets no sync on this screen. Now `ws_tasks` also answers `tasks_due`, and each list or board reading hands it to `PGWsSide.due()` (`workspace-my-tasks-side-count.md`).
- A title cut by the row's ellipsis could not be read short of opening the task: the title now carries the whole text as its `title`.

## What read clean?
- No PHP message in the page and no console error in any state. No horizontal scroll at 390 px; the board's columns snap sideways as drawn.
- The counts in the views control match the rows; the empty search shows "Nothing found" with Clear; My time hides the filters, search and layout; the add line shows only in Mine and stays above the empty screen; Enter, Tab and an empty title behave as `workspace-my-tasks-add-line.md` says.
- A long word or URL is cut in a row and wraps on a board card.

## What went to an issue?
- #12436: in the Workspace a bare input inside `.pg-input` (the add line, the bar's search) draws a second focus box inside the field's glow, because `body.workspace *:focus-visible` outranks `.pg-input > input { outline: 0 }`. Its fix is in `backend.src.css`, which open PRs held that day.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-11.md, docs/memory/workspace/workspace-my-tasks-screen.md, docs/memory/workspace/workspace-my-tasks-side-count.md, docs/memory/workspace/workspace-menu-tools.md
