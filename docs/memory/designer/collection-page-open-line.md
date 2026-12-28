---
name: collection-page-open-line
description: The Pages window's line under a collection whose own page visitors can open, and "Move to the private folder" beside it - when it shows, what the press does, who has it
module: collection_pages
---

## When does the Pages window show the line?
- "Visitors can open the form of the page “…”." stands under a collection's row when its own page is on the site (not a draft) in a folder with Public, Guest or Registration access, its own or inherited (`_pgCollFormOpen()`). The row then has no "Closed to visitors" lock.
- Not in a Private or Membership folder, not on a draft, not on a form that is no collection.
- Read from the folder list of Page Settings (`data-access`, `_pgFolderAccess()`) each time the window is drawn, so a folder chosen there and not saved yet counts. Nothing is stored.

## Why a line and no move by itself?
- Architect (2026-12-28): the page is not moved by an update and the site is not changed: staff may have opened such a form on purpose. The window tells it, and a person moves the page, one page a press.

## What does "Move to the private folder" do?
- It asks `designer/collection_pages` op `folder` for the collections' private folder (`pg_coll_pages_folder_id()`, made when there is none; `collection-with-pages-folder.md`) and sets it as the page's folder in the editor, as Page Settings would. The row gets the changed dot and a message says the page moves once saved: Save or Publish writes it, with the save's own checks of the page and the folder.
- A folder made at that moment is added to the folder list of Page Settings, or the open page would lose its choice.
- At content level, in view mode and on a page the person may not edit, the line stands without the press.

## Where is the code and the test?
- `_pwOpenFormHtml()` in `assets/js/style_designer_pages.js`, `_pgCollFormClose()` in `style_designer.src.js`, styles `.sd-pw-open*`. `tests/designer_pages_window_test.php`.
Related: docs/memory/designer/designer-pages-window.md, docs/memory/designer/collection-with-pages-folder.md
