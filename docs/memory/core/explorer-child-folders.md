---
name: explorer-child-folders
description: Which subfolders the File Manager listing, its menu tree and the folder pickers show (pg_explorer_child_folders()): folder map only, no binned folder outside the bin (#13444)
---

## Which subfolders does a listing show?
- Everything that lists subfolders (the File Manager listing, the main menu's File Manager tree, the Move/Copy folder choices, the folder pickers) goes through `pg_explorer_child_folders()` in `view_folder_and_files_f.php`. It reads the `folder` table itself (for the style and owner names), then keeps a row only through `pg_explorer_child_rows_kept($rows, $map, $binned)` (pure, tested in `tests/explorer_child_folders_test.php`).
- A row must be in `pg_explorer_folder_map()`: that map drops the folders of direct messages the signed-in account is not one of the two people of (`pg_explorer_direct_folders_hidden()`), so staff do not see them by name in the listing or the tree.
- A row in the Recycle Bin (`pg_folder_binned()`: the bin or below it) is dropped, except when the listed folder is itself in the bin: the bin's own listing goes through the same function and shows its binned children.

## Why was this changed?
- #13444: the function read the table with its own SQL, so administrators saw other people's direct-message folders under the Workspace folder, and a basic user (role 3) whose granted folder was deleted into the bin still saw it at the top of the tree: its parent, the bin, is not granted, so it was taken for a top of the granted forest. Only the bin folder itself had been skipped, and only for a folder's children.

## Does a copy take a hidden folder along?
- No (#17561). `pg_explorer_copy_folder()` reads the subfolders itself and drops the ones in `pg_explorer_direct_folders_hidden()` (`pg_explorer_copy_child_ids()`), without a message; Paste and Duplicate answer "could not be found" for such a folder, or a file in it, named by id. Before, a copy of the Workspace folder gave staff the files of other people's direct messages.
