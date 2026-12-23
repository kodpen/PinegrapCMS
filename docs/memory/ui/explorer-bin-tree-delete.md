---
name: explorer-bin-tree-delete
description: File Manager with the Recycle Bin open: Delete on a folder of the menu's tree moves it to the bin; Delete Permanently on a folder outside the bin deletes nothing (explorer_hard_delete)
---

## What does Delete on a folder in the tree do while the Recycle Bin is open?
- The same as with any other folder open: it goes to the Recycle Bin, after its name is typed, or at once with Undo when it is empty (`tree_delete` in `view_folders.php`). The tree never lists the bin or a folder in it ([[explorer-child-folders]]), so a folder of the tree is always a live one.
- Before: the listing on the right decided. With the bin open the window was "Delete Folder and Contents", and typing the name deleted the live folder with its pages and files for good.
- The Delete key and the selection bar act on the rows of the listing, never on the tree; the store's tree always sends a product group to the bin.

## Why did a failed first load show no bar under the listing?
- `state.items` began as an empty array; the bar counts `state.items.folders`. It begins with a listing's shape since #18789.

## What does the server do with a permanent delete of a folder that is not in the bin?
- `explorer_hard_delete` deletes a picked folder, page or file only when the folder it lies in is the bin or below it (`pg_explorer_lies_in_bin()`, #18789). Anything else is left alone and counted with the rows no longer in the list: restored in another tab, or sent by a tab opened before this was so. The bin's own folder is refused the same way.
- A site whose database has no bin yet (`pg_recycle_ready()` false) keeps the permanent delete, asked with the folder's name.
- Empty Recycle Bin and the daily purge ask `pg_recycle_entry_in_bin()` ([[recycle-bin-stale-records]]).

## Do other ways delete a folder?
- The External API (`api_folders_delete()`) and the Workspace assistant (`ai_content_kinds.php`) delete only an empty folder, for good, and refuse one with anything in it.

Tests: `tests/explorer_bin_gone_test.php`, `tests/explorer_bin_tree_delete_test.php`.
