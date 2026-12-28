---
name: record-drag-hunt
description: Bug hunt of a record dragged into a talk or a channel box and of "Ask the assistant" in the list rows' menus (#22626): what was fixed, what read clean, what was left
---

## What was looked at?
- `workspace_ref_drag.js`, `pgAssistantPanel.ask()`, `pg_list_table_ref()`, `pg_list_row_ask_menu()`, the driver's `row()`, the lists that carry the tag, the File Manager's drag, a file from the computer over the same box. Chromium, 1440 px and 390 px with touch, light and dark.

## What was fixed?
- The tag went to the end of the assistant's field, not to the caret.
- Ctrl+Z after a drop did nothing in the column's field, and in a channel's box took the words typed just before with it.
- A list's row dragged by its name dropped the address of the record's screen, by its picture nothing.
- With the column open, selecting text in a quick edit field dragged the row away.
- A tag over the field's length limit was refused without a word; on a phone the notice stood behind the column.
- A file from the computer let go over the assistant's box opened in a new tab.
- How each works now: `record-drag-into-assistant-column.md`, `record-drag-from-panel-lists.md`. Tests: `tests/record_drag_hunt_test.php`.

## What read clean?
- Escape, a drop outside, and a row removed or drawn again during the drag leave no drop state behind.
- Names with HTML, quotes, `#`, an emoji, 300 characters, right-to-left letters, and no name at all.
- A drop into a selection keeps the selected words; a channel's draft with a dropped tag comes back after a reload.
- "Ask the assistant" on the five lists at both widths: no sideways scroll, the tag in the field, the focus there. Cancel Order is delegated, so a row read later has it; Experiments shows only to the roles that may open it.

## What was left?
- Several picked rows or files dragged together put in one tag: #22640 (a product call).
- Not tried: Firefox and Safari, a real phone, a message's box in edit mode, each role in a browser (read in the code only).

Related: docs/memory/workspace/record-drag-into-talk.md, docs/memory/workspace/record-drag-from-file-manager.md
