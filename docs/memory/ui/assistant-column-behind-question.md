---
name: assistant-column-behind-question
description: Below 1200 px the Assistant column waits behind a question window (pgConfirm, ws-ask): the data-pg-question sign, which windows carry it, what stays in place, focus and Escape (#22216)
module: assistant_panel
---

## Why was a delete button under the Assistant column? (#22216)
- The open column moved into every modal window. Between 768 and 1199 px it lay over a 500 px question's text, Close and action button; on a phone it covered the whole question when a Workspace drawer had opened it, and the focus was lost.
- Now a window marked `data-pg-question` never takes the column in below 1200 px, wherever the question was opened: the page, a drawer over the column, the column itself (`covered()` in `assets/js/pg_assistant_panel.js`).
- From 1200 px nothing changed: the question takes the column in and keeps to its left (PR #22220).

## Where is the column meanwhile?
- Where it was: `hostWanted()` passes over the question and takes the window under it, so a question over Site Settings leaves the column in Site Settings. The same holds for a window one of its own cards opened (`data-pg-assistant-own`).
- It does not move, so the typed text, caret and scroll places stay. It is behind the backdrop and inert; a screen reader meets the question alone.
- A tablet turned across 1200 px with a question open: `covering`'s `change` calls `place()`. Turned below 768 px, the page behind the column is now made inert (`phone`'s `change` handed its event to `shield(off)`, which gave the page back instead).

## Which windows carry the sign?
- `pgConfirm` (`backend.src.js`), the Workspace's `ask()` (`#ws-ask`, now with `aria-modal`), the editor's "choose from" window (`pg_ckeditor_picker.js`).
- The screens' own small windows (500 px or less) that ask before one act: delete, clear, cancel, refund, send again, publish, take back, rename a file, payment received. The list: `tests/assistant_panel_window_test.php`.
- Without it: Site Settings, forms that make or edit something, pickers, the designer's windows.

## A new small window that asks something?
- Put `data-pg-question` on its `<dialog>`, after its `aria-labelledby`, and add it to the test's list. Without it the column covers its buttons between 768 and 1199 px.

## Keys?
- Focus goes into the question and back to the button that opened it; on a phone, when that button is behind the column, to the column's field.
- Escape shuts the question alone; the column stays open, with reduced motion too.

## What was seen and left?
- Site Settings itself: from 768 to 1199 px the open column covers its Close and Save (and the pane's help). Shutting the column shows them.
- From 1200 px, a question opened by script while the caret stands in the column's field puts the caret back at the start; the old code did the same.

## Tests?
- `tests/assistant_column_place_test.php` (runs the scripts at a given width), `tests/assistant_panel_window_test.php`.

Related: docs/memory/ui/assistant-panel-over-window.md, docs/memory/ui/assistant-column-escape.md, docs/memory/ui/assistant-column-place-kept.md
