---
name: explorer-bin-own-names
description: File Manager inside the Recycle Bin: the breadcrumb, "Recent", refusals and the name "Delete permanently" asks for are an item's own, never the parked pgbin_<id>_ one (pg_explorer_own_name())
---

## Under which name is a binned folder, page or file shown?
- Its own. `pg_explorer_own_name($name, $id)` (`view_folder_and_files_f.php`) takes the parked `pgbin_<id>_` prefix off; another row's prefix stays. Whatever the File Manager answers from `folder_name`, `page_name` or `files.name` of a row that can be in the bin goes through it.
- It reads: the breadcrumb (`pg_explorer_breadcrumb()`), the open folder's name (`current` of `explorer_list`), the folder of a page or file, the bin's rows and origin badge, the refusals of a move (`handle_items.php`), of a second "Move to Recycle Bin" from an old window, of "Make it the home page again" and of a permanent delete (`pg_recycle_hard_delete_item()`), and the path of the folder that holds a restored folder's name (`pg_explorer_holder_entry()`).
- `pg_delete_page_record()` reads `pg_recycle_display_name()` instead: other modules load `recycle_bin.php` without the explorer, where `pg_explorer_own_name()` does not exist. The site log's lines keep the raw name.
- Outside the File Manager: `pg_row_own_name($name, $id)` and `pg_row_shown_name($name, $id, $folder, $bin)` (`includes/fn/auth.php`) load that same function; the second leaves a row that is not in the bin itself under its stored name. Who uses them: `ui/binned-row-name-kept.md`.
- Symptom before (#17415): opening a binned folder `Docs` showed `pgbin_306_Docs` as the breadcrumb's last part and in "Recent".

## Which name does "Delete permanently" ask for on a binned folder?
- Its own (`Docs`): `folder.name` in the answer of `pg_explorer_handle_delete_check()`. The script (`openDeleteFolderModal()`, `view_folders.php`) shows that value and compares what is typed with it; the delete itself (`explorer_hard_delete`) goes by id and checks no name. Before (#17410), it showed and asked for `pgbin_306_Docs`.

## What does "Recent" show for a binned folder?
- The folder that is open, under the name the listing gave. After a reload the server confirms the saved entries (`pg_explorer_side_folder_shortcut()`) and leaves binned folders out, so only the open one is drawn.
- The name saved in the browser (`pg_explorer_recent_files`) is never drawn, only the server's: an entry an older version saved under the parked name needs no cleaning, and the next visit rewrites it.

Tests: `tests/explorer_bin_folder_name_test.php`.
Related: docs/memory/core/explorer-restore-notes.md, docs/memory/ui/binned-row-name-kept.md
