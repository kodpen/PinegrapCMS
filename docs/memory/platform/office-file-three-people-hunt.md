---
name: office-file-three-people-hunt
description: Bug hunt of a Word document and an Excel sheet three people work on (2026-12-23): saves at once, uploads, rename, move, delete, versions, API
module: office_edit
---

## What was walked?
- On a sandbox, two accounts, a price list (.xlsx, three sheets, formulas, dates, a merged head, hidden rows) and a contract (.docx, headings, table, picture, numbered list), in the File Manager's file window and a channel's preview: two saves at the same moment, a save over a newer file, a rename, a move, the Recycle Bin and a deletion for good while another window is open, an answer that never came, earlier versions, the download.

## What was fixed?
- The file window's Save gave the file back the name, folder and description it had when the window opened, over a colleague's rename or move. The window sends each field as it was opened (`name_was`, `folder_id_was`, `description_was`, `design_was`); `pg_explorer_file_save_unmoved()` puts one nobody moved back to what is stored (`ui/explorer-file-window-stale-save.md`).
- Cells or words typed while a save ran were gone when the saved file was drawn, and the head said "Saved". The view stands still until then (`view.hold()` in `pg_office_view.js`: `inert`, the focus kept, given back after a refusal). A name, description or text typed meanwhile in the file window stays and reads "Unsaved changes".
- A channel's preview closed during a save that was then refused took the changes with it. Close waits for the answer: stored, the window closes; refused, it stays.
- Leaving or reloading the page with unsaved changes in either window did not ask.
- A save whose answer was lost: the retry sent a second edited copy, or told people that their own save was somebody else's change. The Office and text saves carry a `send_key` (`workspace/panel-write-sent-again.md`).
- A file renamed, binned or written over while a large workbook was being rebuilt came back under its old name, or the other change was undone. `pg_office_still()` compares the version again before the parts go in and before the file is replaced (read in the code, pinned by a test).
- A message's earlier version whose file was deleted for good looked like the others and did nothing when pressed. It is dimmed and says "its file was deleted"; the rows start with the time and who replaced it, which the narrow menu cut off.

## What read clean?
- Tried: of two saves at once one is stored and the other refused with its changes kept; the message, its versions, the File Manager's row and the download carry the same file after a replace, a rename, a move and the bin; a binned file is not saved from the file window ("Restore it first") and still opens in its channel.
- Tried: the saved files read back by openpyxl and python-docx: formulas and their results, dates, number formats, merge, hidden rows, frozen rows, Turkish text, styles, list, table and picture kept, every XML part well-formed.
- Read: the API's edit and replace (409 `changed_meanwhile`, the race of two replaces).

## What was left?
- A message whose file was deleted for good shows nothing but its time: issue #18951 (`messages.php` was held).
- The preview draws a sheet's hidden rows as ordinary rows; no memory says whether that is meant.
- A refused save's cells cannot be carried onto the newer file: the window keeps them to be read and typed again.
- Not opened in Word or Excel themselves.

Related: docs/memory/platform/office-overview.md, docs/memory/workspace/workspace-office-edits.md, docs/memory/ui/editor-save-keeps-window.md
