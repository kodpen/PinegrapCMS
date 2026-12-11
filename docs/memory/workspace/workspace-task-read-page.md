---
name: workspace-task-read-page
description: The task drawer's read page (TM3): rows that save at once through ws_task_save and the hidden form; column, Labels, fields, Files and sub-tasks on it; New task and More
---

## What does an opened task show?
- The task drawer (`taskDrawer` in workspace.js, shared by every screen) draws an existing task as a page: `PGWsTaskRead.page()` in `workspace_task_read.js`, drawn in `workspace-task-read-drawing.md`.
- Head: the number, the status control (a pill with a caret; its menu the five statuses, the channel's columns under each, the pill reading the column; "Open it again" first on a finished task), "Saved" after a save, the ⋯ menu (`taskMenu()`, "Duplicate" among it), Close. On a phone a Back arrow takes Close's place.
- Then the title changed in place (Enter saves, Esc gives up), "Part of T-n" on a sub-task (`workspace-subtasks.md`), the value rows (Responsible people, Starts, Due, Task priority, Labels, the channel's own fields with the quiet link "Fields", Department, Channel, Repeat, Remind, Estimate), the description with its checklist, the parts folded (Files, Tagged records, Assistant, Time spent, Dependencies, Customer approval, the survey answer, Notes) and "Created by …".
- Labels and field values save on their own, not through the form (`workspace-task-labels-screens.md`, `workspace-task-fields-screens.md`); "Files" and the cover: `workspace-task-files-cover.md`.
- Channel is a link (a task's channel is not changed). A reader who may not change the task gets no pencil, picker or "Edit".

## How is one value saved?
- `taskDrawer.render()` builds the whole form; the page moves it into a hidden `.ws-tr-form`. A row's picker writes that form's field and `saveValue()` sends `taskDrawer.values()` to `ws_task_save`, the form's own action, with its clash check and "Save it anyway".
- After a save the page is drawn again from `ws_task_get`; a refusal draws the task as it was, with the store's sentence in rose under the row (`state.why`).
- Repeat and Remind show their form boxes under the row with Save and Cancel; closing without Save draws the page again, so nothing half-changed rides along with the next save.
- A tagged record added or removed saves at once (`taskDrawer.refsChanged`).
- Answers, due time, refusals: `workspace-task-read-saves.md`.

## What is not a save of the task?
- A checklist tick (`ws_task_tick`) and an item added (`ws_task_item_add`): whoever may tick may tick here. The description's lists are the task's own list (`checklist.own_html`, who ticked and when), an item with "Make a task" or its sub-task's tag; a list carried by a channel message keeps its work box.
- The description is the one value saved by a button: "Edit" opens the form's writing box with "Cancel" and "Save"; Ctrl+Enter saves; Esc asks first only when something was written.
- Status changes go through `taskDrawer.setStatus()`, which asks a survey follow-up's outcome and confirms starting a task that waits for others.

## What does New task show?
- `PGWsTaskRead.newForm()` rearranges the same form: Title, Description, Responsible people, Due beside Task priority, then "More" (Starts, due time, reminder, repeat, estimate, department, Post the card in, Tagged records). "More" starts open when the place it was opened from set one of those (`defaults`).

## Keys and phone?
- Esc closes an open picker first, then the drawer; arrows move in a menu and by a day and a week in the month. Folds keep open while the same task is drawn again.
- At 575.98 px and under, pickers are bottom sheets with 44 px days and rows; the label column is 104 px.

## Where are the styles and texts?
- `backend.src.css`, the `.ws-tr-*` block; the title size is `--pg-text-record-title`.
- Close's Bootstrap auto margin is 0 here, or "⋯" stands mid-head (#14944). Texts: the `tr_*` keys of `ws_js_strings()` (`includes/workspace/screen.php`).

## Why?
- Owner (2026-11-27): an opened task was a long form of every field; now a page to read, each value changed in place. TM3 (#12119); `workspace-my-tasks-screen.md`.
