---
name: bug-hunt-areas-file-manager
description: Bug hunt of the File Manager screen (2026-12-01): toolbar and New menu, right-click menu and its New submenu, list and grid, selection, search, preview; three faults fixed, what read clean
---

## What was the area?
- The File Manager (`view_folders.php`): the toolbar and its New menu (New Document, Spreadsheet, Image and Presentation ask the name first since #12649 and #12652, an owner decision), the right-click menu and its New submenu, folders, upload, rename, move, delete, the preview pane, the list and grid views, selection, search.
- Opened on a sandbox at 1,440 and 390 px, light and dark: the root folder, a folder of 165 pages and files, the design files folder (95 files) in both views; New menu, each New entry's window, New Folder, Create File, the upload window, right-click on an item and on empty space, the New submenu, Ctrl+click selection, F2, Delete, Space (Quick Look), search with and without hits, the More menu on a phone.
- Code read: the New menu and `newActions()`, `showMenu()` and its action switch, `askNewFileName()` / `submitNewFileName()`, `createFile()`, `createOfficeFile()`, `revealCursor()`, the list heading builder and its CSS, `pg_explorer_handle_new_name()` and `pg_explorer_new_name_check()` in `includes/explorer/handle_items.php`, `prepare_file_name()`.

## What did it fix?
- The right-click New submenu had no New Spreadsheet or New Document, which the toolbar's New menu offers wherever Create File is. Now both, after Create File, greyed as it is (`platform/office-new-files.md`).
- In the list view each arrow key scrolled the table 12 px sideways when its columns overflowed the pane, cutting the icons: `revealCursor()` used `scrollIntoView()` with inline 'nearest' on a row wider than the pane. Now `revealVertically()` keeps the pane's sideways scroll (`ui/explorer-list-headings.md`).
- Sortable list headings were in mixed case ("Adı", "Türü") beside capital ones ("MASAÜSTÜ STİLİ"): the reboot's `button { text-transform: none }` beat the `th`'s capitals. Now every heading is in capitals; the Flags column is 104 px wide so its heading fits.

## What read clean?
- No page or console error in any state at either width or theme.
- The name window: the default numbered, a typed extension not doubled, a blank or taken name refused in the window, Cancel and Escape make nothing, one window at a time; Presentation takes a title.
- New Folder names in place (New File asks its name first since #12793); Delete sends to the bin with Undo; F2, Space, search's empty state and the status bar count; the phone's toolbar, New menu, name window and More menu.

## What was left?
- At 1,440 px with the tree and the preview pane open the list's columns overflow the pane and scroll sideways: the columns appear by viewport width (`listBreakpointMet()`), not the pane's; a layout question, not changed here.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/ui/explorer-new-file-name.md
