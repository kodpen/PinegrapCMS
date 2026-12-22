---
name: explorer-bin-own-names
description: File Manager inside the Recycle Bin: the breadcrumb, the open folder, "Recent" and the refusals say an item's own name, never its parked pgbin_<id>_ name (pg_explorer_own_name(), #17415)
---

## Under which name is a binned folder, page or file shown?
- Its own. `pg_explorer_own_name($name, $id)` (`view_folder_and_files_f.php`) takes the parked `pgbin_<id>_` prefix off; another row's prefix stays. Whatever the File Manager answers from `folder_name`, `page_name` or `files.name` of a row that can be in the bin goes through it.
- It reads: the breadcrumb (`pg_explorer_breadcrumb()`), the open folder's name (`current` of `explorer_list`), the folder of a page or file, the bin's rows and origin badge, the refusals of a move (`handle_items.php`) and of a permanent delete (`pg_recycle_hard_delete_item()`).
- Not yet: the "Delete permanently" confirmation of a binned folder (`pg_explorer_handle_delete_check()`, `handle_recycle.php`) shows the parked name and asks for it to be typed.
- Outside the File Manager: `pg_row_own_name($name, $id)` and `pg_row_shown_name($name, $id, $folder, $bin)` (`includes/fn/auth.php`) load that same function; the second leaves a row that is not in the bin itself under its stored name. Who uses them: `ui/binned-row-name-kept.md`.
- `pg_delete_page_record()` keeps the raw name: other modules load `recycle_bin.php` without the explorer, where the helper does not exist.
- Symptom before (#17415): opening a binned folder `Docs` showed `pgbin_306_Docs` as the breadcrumb's last part and in "Recent".

## What does "Recent" show for a binned folder?
- The folder that is open, under the name the listing gave. After a reload the server confirms the saved entries (`pg_explorer_side_folder_shortcut()`) and leaves binned folders out, so only the open one is drawn.
- The name saved in the browser (`pg_explorer_recent_files`) is never drawn, only the server's: an entry an older version saved under the parked name needs no cleaning, and the next visit rewrites it.

Tests: `tests/explorer_bin_folder_name_test.php`.
Related: docs/memory/core/explorer-restore-notes.md, docs/memory/ui/binned-row-name-kept.md
