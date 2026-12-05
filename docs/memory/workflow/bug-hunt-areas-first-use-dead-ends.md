---
name: bug-hunt-areas-first-use-dead-ends
description: Bug hunt of first-use-dead-ends FU2, FU3 (2026-12-03, #13119): New menu, close question, single Delete in the panel dialog; two faults fixed, issue #13121
---

## What was read?
- FU2 (#12793): the New menu's rows and the right-click New submenu (`newActions()`, `updateCreateLinks()` in `view_folders.php`), the name window (`askNewFileName()`, `explorer_new_name`), `pg_explorer_new_*()` and the create handlers (`includes/explorer/handle_items.php`), the close question (`requestCloseFileEditor()`, `saveFileEditor(closed)`).
- FU3 (#12797): the three `data-confirm-content` handlers and `pgConfirmClick()` (`backend.src.js`), the bulk branch, `pgConfirm()`, every `data-confirm-content` control in the PHP screens scanned for its delete variant and for a script of its own that asks too.
- On a sandbox: New File (a name, a `.docx`), the close question's three answers, the Sends list's row Delete (yes, no then Return) and the same Delete from its Details panel, the designer's Delete.

## What was fixed in #13119?
- The designer's design menu › Delete asked twice, first with Delete focused: the shared handler served its `data-confirm-content`; now `no-submit` (`ui/confirm-button-panel-dialog.md`).
- An empty .docx/.xlsx/.pptx/.ods was deleted from the disk by its preview (`platform/office-empty-file-kept.md`).

## Which issue was opened?
- #13121: New File named with a binary ending makes an empty file nothing opens; keep, convert or refuse is a behaviour choice.

## What read clean?
- The New menu and the right-click submenu offer the same rows in every area (folder, flat views, catalog, backups, short links, bin); the "Created as {name}." notice for each kind; a taken name refused; Cancel makes nothing.
- The close question: Save and close saves then closes, a refused save keeps the window, Escape and Cancel go back, Close without saving closes.
- A list row's Delete deletes its own row, from the row or the Details panel; Cancel sends nothing and a later Return posts nothing; a delete opens with Cancel focused.

## What is left?
- The bulk branch's dialog (Delete Selected) still draws the old `btn` buttons and a close button while a row's Delete draws look A.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/plans/first-use-dead-ends.md
