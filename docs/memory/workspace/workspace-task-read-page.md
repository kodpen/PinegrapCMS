---
name: workspace-task-read-page
description: The task drawer's read page (TM3, TL1 to TL4): value chips that save at once through ws_task_save and the hidden form; which file holds the top, the parts, the foot, the task menu and New task
---

## What does an opened task show?
- The task drawer (`taskDrawer` in workspace.js, shared by every screen) draws an existing task as a page: `PGWsTaskRead.page()` in `workspace_task_read.js`, drawn in `workspace-task-read-drawing.md`.
- Head: the number, the status control (a pill with a caret; its menu the five statuses, the channel's columns under each, the pill reading the column; "Open it again" first on a finished task), "Saved" after a save, the ⋯ menu (`taskMenu()`, a bottom sheet on a phone: `workspace-task-menu-sheet.md`), Close. On a phone a Back arrow takes Close's place.
- Then the top (`workspace-task-page-top.md`): the cover, the channel link with "Part of T-n" on a sub-task (`workspace-subtasks.md`), the label chips, the title changed in place (Enter saves, Esc gives up), the value chips and "Add"; then the description, the parts that hold something, "Created by …" and the foot (`workspace-task-page-under-chips.md`).
- Labels and field values save on their own, not through the form (`workspace-task-labels-screens.md`, `workspace-task-fields-screens.md`); "Files" and the cover: `workspace-task-files-cover.md`.
- A task's channel is not changed. A reader who may not change the task gets no picker, "Add" or "Edit".

## How is one value saved?
- `taskDrawer.render()` builds the whole form; the page moves it into a hidden `.ws-tr-form`. A chip's picker writes that form's field and `saveValue()` sends `taskDrawer.values()` to `ws_task_save`, the form's own action, with its clash check and "Save it anyway".
- After a save the page is drawn again from `ws_task_get`; a refusal draws the task as it was, with the store's sentence in rose under the chips (`state.why`); words written stay. New task: `workspace-task-new-form.md`.
- Repeat and Remind show their form boxes under the chips with Save and Cancel; closing without Save draws the page again, so nothing half-changed rides along with the next save.
- A tagged record added or removed saves at once (`taskDrawer.refsChanged`).
- Answers, due time, refusals: `workspace-task-read-saves.md`.

## What is not a save of the task?
- A checklist tick (`ws_task_tick`) and an item added (`ws_task_item_add`): whoever may tick may tick here. The description's lists are the task's own list (`checklist.own_html`, who ticked and when), an item with "Make a task" or its sub-task's tag; a list carried by a channel message keeps its work box.
- The description is the one value saved by a button: "Edit" opens the form's writing box with "Cancel" and "Save"; Ctrl+Enter saves; Esc asks first only when something was written.
- Status changes go through `taskDrawer.setStatus()`, which asks a survey follow-up's outcome and confirms starting a task that waits for others.

## Keys and phone?
- Esc closes an open picker first, then the drawer; in the title it gives up a typed change, else closes the drawer (#15288); arrows move in a menu and by a day and a week in the month. A part shown from "Add to the task" stays shown while the same task is drawn again.
- At 575.98 px and under, pickers and "Add to the task" are bottom sheets with 44 px days and rows; chips are 36 px.

## Where are the styles and texts?
- `backend.src.css`, the `.ws-tr-*` block; the title size is `--pg-text-record-title`.
- Close's Bootstrap auto margin is 0 here, or "⋯" stands mid-head (#14944). Texts: the `tr_*` keys of `ws_js_strings()` (`includes/workspace/screen.php`).

## Why?
- Owner (2026-11-27): an opened task was a long form of every field; now a page to read, each value changed in place. TM3 (#12119); `workspace-my-tasks-screen.md`.
- Owner (2026-12-12, `workflow/decisions-made-workspace-69.md`): its value rows and fold rows became chips, "Add", parts only when filled and a foot; no table, column or API route was added and every value saves as before.
