---
name: explorer-row-tips-redraw
description: File Manager list and tree rows hide their title popover before a redraw (hideRowTips()); a popover left by a redrawn row stayed at the top left and took the first Escape (#12793)
---

## What was the fault?
- A row's title (the file or folder name) shows as a hover popover (`pgBindTitlePopovers()` in `backend.src.js`). A list or tree redrawn under the pointer (the reload after a new file, a save, Save and close) removed the row, and its popover never hid: it stayed at the page's top left (left 8 px, top 0) with the old name.
- A popover left shown also takes the first Escape: Bootstrap's tooltip and popover put a capture handler on the document that hides the tip and stops the key. In the file window's close question Escape then did nothing.

## What does the screen do now?
- `hideRowTips(scope)` in `view_folders.php` hides the popover or tooltip of every titled element in the content (`renderContent()`) and in a tree branch (`loadTreeChildren()`, `loadCatalogTreeChildren()`) before their markup is replaced.
- The close question (`requestCloseFileEditor()`) also removes any `.popover.show` / `.tooltip.show` before it opens, so Escape answers Cancel (`ui/explorer-file-window-head.md`).

## How was it found?
- On a sandbox (2026-12-01), making files from the New menu and closing the file window with Escape at 1440 and 390 px. Not covered by a unit test: the path is the browser's events.

Related: docs/memory/ui/explorer-file-window-head.md, docs/memory/ui/explorer-new-menu.md
