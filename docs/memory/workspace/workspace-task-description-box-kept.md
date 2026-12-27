---
name: workspace-task-description-box-kept
description: The task page's open description box stays with its words while a label, a cover, a field or a note is saved (#17681): redraw() carries it, which file tags it takes, what still drops it
---

## What keeps the description's open box when something else is saved?
- `redraw()` carries it by default: a label, "Use as cover", the cover box, the window "Task fields", a field's value, a note. Only the page's own save (`saveValue()`, it stores the words) and "Cancel" (`giveUp()`) say `writing: false`.
- A file tagged in the store meanwhile (a picture added from the cover box) joins `lateFiles` (`filesCame()`), so the next save keeps it.
- The words had the focus when the answer came: they keep it, at the caret; else the focus goes where the save asks (the label picker opens again).
- "Save" and "Cancel" of a carried box work on `drawer.page`, the page drawn last; the one they were wired on holds an older task.
- Why: before #17681 each of these closed the box and the words were gone without a question.
- A new status (the pill, "Start work", "Mark done") and the "⋯" menu carry it too: `PGWsTaskRead.again()` reads the task and draws the page in place; `open()` of the drawer draws a new box, with the words kept in the browser (`workspace-task-note-draft.md`).

Tests: `tests/workspace_task_read_test.php`.

Related: docs/memory/workspace/workspace-task-read-saves.md, docs/memory/workspace/workspace-task-files-adding.md
