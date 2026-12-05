---
name: explorer-new-menu
description: File Manager New menu rows named one way (New File, New Page, New Page (Legacy)), New File asking its name, the "Created as {name}." notice (#12793)
---

## What are the New menu's rows?
- In this order, in Title Case: "New Folder", "Upload Files or Folders", "New File", "New Spreadsheet", "New Document", "New Image", "New Presentation", "New Page" (the designed page, `new_visual_page`, for a designer), "New Page (Legacy)" (the classic page screen, `add_page.php`, in its place for a designer; plain "New Page" for whoever has only that one). "Create Backup" and "Short Link" stay as they were.
- Before #12793 the rows were named three ways: "Create File", "Add Page", "Add Page (Legacy)". The right-click New submenu reads the same `L` texts.
- In the catalog the rows keep what they open: "New Product Group" and "New Product". Which row shows where (catalog, backups, short links, flat views) is `updateCreateLinks()` in `view_folders.php`; the tour's New step names the rows (`ui/explorer-tour-texts.md`).

## What does New File do?
- Asks the name in the window the other file rows use (`askNewFileName('txt', …)`, `ui/explorer-new-file-name.md`): title "New File", opened on "New file" made unique, ".txt" beside the field.
- An ending typed for it is kept ("notes.md", `pg_explorer_new_typed_ending()`: letters and digits after the last dot, starting with a letter, so "Plan v1.2" becomes "Plan v1.2.txt"); ".txt" beside the field hides while one is typed. A blocked ending (".php") is refused by the upload rule.
- A binary ending the upload rule allows (".docx", ".png", ".pdf") is kept too, and an empty file is written under it that nothing opens (the file window says "The file could not be read."). Keep, make as that kind, or refuse is an open behaviour question (#13121); the two ways asked are in that issue.
- Create: `explorer_create_file` with the whole name, checked by `pg_explorer_new_name_check('txt', …)`: a taken name is refused, not numbered. The file is selected and opened in the file window to write in, as a new document is. It used to make "New_file.txt" at once and ask the name in place.
- `create_file.php` stays at its own address.

## When is "Created as {name}." said?
- When the stored file name is not the typed one: a file name is its address, so `prepare_file_name()` turns "Toplantı notları" into "Toplanti_notlari.txt". `pg_explorer_new_created_notice()` compares the typed name with its ending against the stored one; the window's check answers it as `notice`.
- New File, New Document, New Spreadsheet: the toast (amber) once the file window has opened on the new file (`openMadeFile()`): on a phone the window covers the page and a toast said before it was hidden under it. New Image and New Presentation are written at the canvas save: the save's toast says "Created as {name}." when the saved name is not the typed one (or the canvas save numbered it), "{name} was created." otherwise.

## How is it tested?
- `tests/explorer_new_file_name_test.php` (`test_explorer_new_menu_rows`, `test_explorer_new_created_notice`), `tests/explorer_handle_items_test.php` (`test_explorer_new_file_name`).

Related: docs/memory/ui/explorer-new-file-name.md, docs/memory/platform/office-new-files.md, docs/memory/ui/explorer-file-window-head.md
