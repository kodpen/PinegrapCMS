---
name: workspace-task-page-under-chips
description: The task page under the chips (TL2): the description's heading and bar, parts only when filled, "Files" as tiles, the two newest notes, the foot with a note box and the next step
---

## What stands under the chips?
- `description()` in `workspace_task_read.js`: the heading "Description" (13.5 px, weight 680), a 72 px bar and "3/5" beside it when the description holds a list, "Edit" at the right; the text 14.5 px; checklist rows 42 px with a 20 px box, "Add an item" last.
- A checklist row (`.ws-tr-desc-text .ws-check`): a grid of `minmax(0, 1fr)` and `auto`, 8 px apart. Column one: the box level with the words' first line, "who · when" (11 px, third tone) a line under the words. Column two: one end part, level with the first line.
- The end part: under a pointer from 576 px the pill "Make a task" on hover and focus, the row gray (`@media (hover: hover)` only). On `hover: none` or under 576 px a `.pg-icon-button` "⋯" ("Item actions") instead, opening the page's picker: the item's words, then "Make a task", which presses the pill. Both drawn by `ws_check_task_html()`, wired in `subTasks()`.
- An item made into a task: its tag at the row's end, under the words on a phone, no "⋯". A reader who may not change the task: no end part.
- The writing box under 576 px: the tools on one line, "Cancel" and "Save" on the next at the right (`.ws-grow` breaks the line).
- No description and no list: a 48 px tinted box "Add a description…" opening the writing box, for who may change the task; a reader gets no part.

## Which parts are drawn?
- `partKeys()`: only those holding something, open under their heading and count, in today's order: Files, Tagged records, Assistant, Time spent, Dependencies, Customer approval, the survey answer, Notes. Time spent holds something once time is logged or a timer runs. Time, links and approvals draw themselves again: `figures()` keeps their headings' counts (#23460).
- An empty part stays in the page hidden: its tile of "Add to the task" shows it, scrolls to it and focuses its first field (`openPart()`); it stays shown on a redraw. A refused file or record shows its part with the sentence.
- "Files": tiles 104 by 78 px in a line that scrolls sideways, the cover's first, "Add" at the heading's right (`fileTiles()`, `workspace-task-files-card.md`).

## How are the notes shown?
- The two newest, oldest of them first (`notesShown()`), each as `noteNode()` of workspace.js draws it, with its face at 28 px; "Show all n" at the heading's right shows every note.
- A note written, changed or deleted draws the page again: `taskDrawer.notesDrawn`, set by the page, takes the place of `drawNotes()`; `render()` clears it.

## What is the foot?
- The drawer's footer: "Write a note…" (a pill, 38 px in the drawer, 44 on a phone) that becomes the note's writing box when pressed (Esc on an empty box gives the pill back), and one button (`footStep()`): "Start work" filled on a task to do, "Mark done" in the done tone on one in progress or waiting, none on a finished task or for a reader. It goes through `setStatus()`, with its questions.
- No foot when the task has no notes (`task.work` off) and no step.

## What tests it?
- `tests/workspace_task_read_test.php`: `partKeys()`, `fileTiles()`, `footStep()`, `notesShown()`; `tests/workspace_subtasks_test.php`: the row's end part.

## Why?
- Owner (2026-12-12, `workflow/decisions-made-workspace-69.md`): seven fold rows, five of them empty, and the description below the first screen. Step TL2 (#15195); Board B lines 6 to 9, 11, 12 and D line 3 of `workspace-task-look-drawing.md`.
- Owner (2026-12-20, `workflow/decisions-made-workspace-87.md`): on a phone the words had 75 px beside "who · when" and the pill, and "Save" stood off the screen. Step TW1 (#17251), boards C, D, E, G of `workspace-task-window-drawing.md`.

Related: docs/memory/workspace/workspace-task-page-top.md, docs/memory/workspace/workspace-task-window-drawing.md, docs/memory/workspace/workspace-task-read-page.md, docs/memory/workspace/workspace-task-files-card.md
