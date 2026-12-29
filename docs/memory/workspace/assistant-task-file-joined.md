---
name: assistant-task-file-joined
description: When the open task is drawn anew because an assistant's file joined it ("Files", cover, the description's tag): every way a new state arrives compares the files, not the drawer's own reading alone
---

## When does the open task show a file an assistant made?
- At once, whichever way the news arrives: the drawer's own reading every few seconds, the answer to "Stop", "Take back" or a new instruction, a card's decision, a finished drawing, a posted note (`drawWork()` of `workspace.js`).
- `workspace_task_delegate.js` compares the runs' files (`filesMade()`: pictures and canvases, videos, live pages) where it takes the new state, in `update()` and `remade()` through `take()`, and has the page read and drawn anew (`freshTask()`) when there are more. The words being written stay.
- A document is a card and no file, so it draws nothing anew.

## Which fault was it?
- The comparison stood in the drawer's own reading alone. A canvas that came with the answer to "Stop" was then already counted, so no later reading found a new file: its card stood under "Assistant" while "Files", the cover and the description's tag were missing until the page was loaded again (#23259).
- A new caller of `update()` needs nothing of its own; it never compares the files itself.

Tests: `tests/workspace_task_file_joined_test.php` (Node).

Related: assistant-task-made-cards.md, workspace-task-read-drawing.md
