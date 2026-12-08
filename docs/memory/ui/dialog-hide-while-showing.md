---
name: dialog-hide-while-showing
description: pgUI.hide() on a Bootstrap 6 dialog or drawer still showing waits for 'shown' and hides then; one asked while hiding settles on 'hidden' (#14425, File Manager name window, #14399)
---

## What does pgUI.hide() do while a dialog is still opening?
- Under Bootstrap 6, `pgUI.hide(kind, el)`, `pgUI.dialog.hide(el)` and `pgUI.drawer.hide(el)` (and a toggle that would hide) asked between the `show` and `shown` events wait for `shown`, then hide; the promise settles once the dialog is closed.
- Asked while the dialog is already hiding (`.hiding`), the promise settles on `hidden`, not at once.
- A screen's `hide` handler that calls `preventDefault()` still keeps it open, tried once; a show a screen prevented leaves nothing to wait for.
- Each wait gives up after 1.5 s (`SETTLE_AFTER`), as the v5 path does.

## Why?
- Bootstrap 6's `DialogBase.hide()` returns at once while `_isTransitioning` is set (the open animation, about 300 ms) and its promise still resolves. A caller of `hide(el).then(next)` went on with the window still open.
- pg_ui.js marks a `<dialog>` from its `show.bs.dialog` / `show.bs.drawer` event (not prevented) to `shown` or `hidden`, by document listeners in a WeakSet, and `run()` reads that mark. Bootstrap's private `_isTransitioning` is not read.

## What was the symptom?
- File Manager (`view_folders.php`), New › New Document (or Spreadsheet, File): Create pressed while the name window was still opening. `submitNewFileName()` calls `pgUI.dialog.hide(new_file_modal).then(made)`; the file window opened over a name window that never closed. Closing the file window showed the name window again, and its "… created" notice was put in it by `pgUI.hostLayer()`, dimmed under the backdrop (issue #14399, fixed by #14425).

## How is it tested?
- `tests/pg_ui_dialog_hide_while_showing_test.php`: Node against a stand-in keeping DialogBase's rules (show and hide refused while a transition runs, preventable events bubbling to the document, close at the end of the animation).

Related: docs/memory/ui/pg-ui-adapter.md, docs/memory/ui/dialog-result-after-close.md
