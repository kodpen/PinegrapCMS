---
name: workspace-task-window-drawing
description: The drawing of the task window's third look (owner 2026-12-20): seven boards on the real screen at 390 and 1440 px, the checklist row, an item's menu on a phone, the writing box; built by TW1
---

## Where is the drawing?
- `workspace/workspace-task-window-drawing/`: `task-window.html` (the sheet, on `ui/look-sheet/sheet.css`), `task-window-dark.jpg`, `task-window-light.jpg`, `overlay.css`, `shots/` (the real screen in both themes).
- `?theme=light` gives the light sheet, `?lang=tr` the Turkish the owner was shown (agent channel message 4738).
- It is the second way of `workflow/drawing-is-real.md`: pictures of the real task window on a sandbox with `overlay.css` laid over it. Every rule of `overlay.css` reads a class or a token of `backend.src.css`; TW1 moves its rules there as they stand.
- Not CSS alone: the "⋯" button, the item's menu and the tag under the words on a phone were put into the page by the shooting script. The menu on board D is the page's own picker with its rows rewritten.

## Which board is which?
- A and F, the window as it stood (a phone at 390 px, the desktop drawer at 1440 px): no step.
- B the top on a phone (unchanged), C the checklist on a phone, D an item's menu, E the description's writing box on a phone, G the desktop drawer: step TW1 of `plans/task-window-third-look.md`.
- The sheet's numbered list has seven lines; the plan's step says the same in words. Where the two differ the drawing wins.

## What does it settle?
- A checklist row of a task's own list, at both widths: the box, the item's words, one end part. The words take what is left of the row; the box sits at the first line; "who · when" is a line of its own under the words.
- "Make a task": on a phone and any screen that cannot point, a "⋯" at the row's end opening the page's picker with the item's words and "Make a task"; on a desktop the pill in words under the pointer, as before (`workflow/decisions-made-workspace-87.md`).
- An item made into a task: its tag at the row's end on a desktop, under the words on a phone.
- The row's gray ground only under a pointer. The description's writing box on a phone: tools on one line, "Cancel" and "Save" on the next, at the right.

## What came from the look and what is new?
- From the look: the icon button (`.pg-icon-button`), the task page's picker with its label and option row (`openPicker()`, `option()`, `.ws-tr-pick-label`), the sub-task's tag, the writing box's tools and buttons.
- New: no part of its own kind; only the row's layout.

## What was not looked at?
- 834 px; a task opened from a guest room; a task whose Files, Tagged records or Time spent hold something. A channel message's checklist is not on the sheet: it keeps its icon button (`workspace-checklist-to-task.md`).

## How is it shot again?
- A sandbox (`workflow/sandbox-on-windows.md`) with one task: a title of three lines on a phone, a description and a list of four items, two ticked, one made into a task, one long.
- The task window at 390 by 844 and 1440 by 900, device scale 2, `data-bs-theme` dark and light, `overlay.css` added as a style; the sheet at 1,700 px wide, full page.

Related: docs/memory/plans/task-window-third-look.md, docs/memory/workflow/decisions-made-workspace-87.md, docs/memory/workspace/workspace-task-look-drawing.md, docs/memory/workflow/drawing-is-real.md
