---
name: clean-up-tool-folder-files
description: Clean Up shows what a folder it deletes whole holds: the row's file count, the paths opened (first 50, then "and N more"), the list key over them, Fix the selected's confirm count
module: clean_up_tool
---

## Why does a folder's row show its files?
- A retired folder (`assets/templates`, `layouts`, `files`, ...) and a folder in `data/temp` are deleted whole. As one row, a file a site put inside went with it unseen (#16241's hunt). An irreversible delete shows what goes (`workflow/decisions-made-product-228.md`); architect's decision, agent channel message 3491.

## What does the row show?
- `pg_clean_up_folder_row()` (`includes/fn/clean_up_tool.php`): the path and "folder, 14 files" ("folder, 1 file", "folder, no files"). With files it is a folded sub-row (`pg_sub_fold()`) that opens on their paths: the first `PG_CLEAN_UP_FOLDER_SHOWN` (50), then "and N more". None is ticked: the folder still goes whole.
- The head's counts add "N files inside the folders"; `pg_clean_up_list_answer()` returns it as `inside`.

## Where do the files come from?
- `pg_clean_up_folder_files($root, $path)`: every file at any depth, sorted, paths from the software folder; a link is one entry, never followed. `pg_clean_up_read()` and `pg_clean_up_temp_items()` give each folder item its `files`.

## How does the key cover them?
- `pg_clean_up_list_key()` hashes each row's path and every file inside each folder. A file that entered a folder after the list was shown changes the key, so `clean_up_run` deletes nothing and shows the new list.

## What does Fix the selected say?
- It shows no list, so its confirm (`pg_maintenance_scan_fix_effects()`) reads a retired folder on the disk and says "layouts is deleted with the 14 files it holds" (`pg_clean_up_deleted_text()`); a file reads "is deleted" as before.

## Where does the list open in the Tools row?
- On a line of its own across the row: the box (`pgset_clean_up_box`) is the row's last flex item (`pg_maintenance_tools_row_html()`), not inside the text column. Beside the button column it was 186 px wide on a 390 px phone; now 332 px.

Test: `tests/clean_up_folder_files_test.php`.
