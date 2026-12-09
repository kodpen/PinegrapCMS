---
name: bug-hunt-areas-explorer-side
description: Bug hunt of 2026-12-09 on the File and Catalog Manager's tree in the main menu (explorer_side): what was read, the one fault fixed (tap targets on a phone), what was read clean
module: explorer_side
---

## What was the area?
- `includes/fn/explorer_side.php`, `includes/panel/explorer_side.php`, their callers (`pg_menu_explorer_side()` in `includes/fn/output.php`, the action row in `includes/panel/actions.php`, the moved-in pane of `view_folders.php`), `assets/js/explorer_side.js` and its stylesheet rules.

## What was fixed?
- On a phone the tree's branch arrows were 15 x 15 px beside a row-wide link: a tap meant to open a branch opened the folder's page instead. Rows are now 44 px and arrows 32 px under `(pointer: coarse)` (`ui/explorer-menu-tree-touch.md`). Seen on the sandbox at 390 px (both trees) and 1440 px (unchanged).

## What was read and found clean?
- Who sees the panel and each fixed entry: `pg_explorer_side_allowed()` matches the File Manager row (role < 3 or `no_acl_check()`) and the Catalog Manager row (`ECOMMERCE`, role < 3 or the commerce right); Short Links, Shared Folders and Backups follow `view_folders.php`'s `role <= 2`; ERP Files its `$explorer_erp` (never in the catalog).
- A role 3 user limited to some folders: the top lists the roots of the granted forest, a branch only granted folders, the children arrow counts only visible folders; a Manager (2) is never limited to folders.
- Ids from the request: `node_ids` and `shortcut_ids` keep whole numbers only, once each, 25 and 50 at most; anything else (negative, text, nested, float) is dropped.
- Binned and deleted: the bin and binned folders are left out of the rows, the arrow and the shortcuts; a deleted group or folder is not in its map. A branch asked for the bin or a binned folder answers its binned children, but the script draws a branch only under a row it drew, so no screen shows it, and the same person may open the bin on the File Manager.
- Order: folders by `folder_order, folder_name`, groups by `sort_order, name`, as on the explorer's own tree; shortcuts in the order asked; Recent capped at 5 as on the explorer.
- Escaping: the box's attributes and labels through `h()`, rows and shortcuts drawn by the script with `textContent`.

## What was left?
- Nothing open. The eager fetch of every branch kept open in the browser is bounded: the explorer keeps only the current path open (`syncTreeToPath()`).

Related: docs/memory/ui/explorer-menu-tree.md, docs/memory/workflow/bug-hunt.md
