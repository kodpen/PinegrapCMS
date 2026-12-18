---
name: settings-maintenance-scan-clean-up
description: Clean Up in place in Site Settings › Maintenance scan: two doors to one list, read on the click, api.php clean_up_list / clean_up_run, the warning for a path that stays, clean_up.php as a redirect
module: clean_up_tool
---

## Where is Clean Up now?
- In Site Settings › Maintenance scan, never on a screen of its own. Owner (2026-12-13): clean in place and show the list in place (`workflow/decisions-made-product-228.md`). Built in the maintenance-scan plan's MS4 (#15413).
- Two doors, one list: the Clean Up line of the Tools row (box `pgset_clean_up_box`) and the Problems row's "Clean Up: N retired items" line (box `pg_mscan_clean_up_box`). Both buttons come from `pg_clean_up_open_button()`, the list from `pg_clean_up_list_html()` (`includes/fn/clean_up_tool.php`). Test: `tests/clean_up_in_place_test.php`.
- `clean_up.php` only redirects to `pg_settings_link('maintenance_scan', 'pgset-tools')`; the System tools entry, the old dashboard widget's line and a retired file finding's "Open Clean Up" point at the row too.

## How does the list open?
- "Show the list" asks `api.php` `clean_up_list` on the click, never with the pane: the walk of the software folder can be long. While it loads the button reads "Reading the files"; a failed request says "The files could not be read." and the button reads "Try again". "Hide the list" folds it.
- Opened: a `.pg-card-inner` with "To be deleted" and the counts, the rows of `pg_clean_up_list_row()` (escapes the name; a folder's row is `pg_clean_up_folder_row()`, `platform/clean-up-tool-folder-files.md`) in `.pg-clean-up-box` (scrolls past about ten rows, so the dialog never grows past its foot), then "2 files, 1 folder · cannot be undone" and the small danger button "Delete N items", which asks first (`data-confirm-content`). Empty: "Nothing to clean up."
- What it lists is `pg_clean_up_read()`: files in `data/files` with no `files` row, the retired places of `pg_clean_up_file_list()` that exist, everything in `data/temp` but `pg_clean_up_temp_keep()`, and the expired `iyzipay_3ds_state` rows with e-commerce on (one item).

## What does the delete do?
- `api.php` `clean_up_run` (POST, Manager and above, token; `includes/panel/security.php`) holds the scan's lock (`pg_maintenance_scan`), runs `pg_clean_up_delete($key)` and answers `pg_clean_up_run_answer()`: the counts sentence, or "Nothing to clean up."; a path still there is named in a rose warning under the list, not counted, not logged as deleted.
- The danger button carries `data-pg-clean-up-key`, `pg_clean_up_list_key()` of the paths shown; the script sends it as `key`. A list read again with another key deletes nothing: "The list changed since it was shown, so nothing was deleted. Check the list below and delete again." under the new list (#16241). Fix the selected shows no list and passes no key.
- A Figma work file in `data/temp` is stopped first (`pg_figma_import_stop_path()`), as before.
- With no retired place left, `tool:clean_up` leaves the stored scan (`pg_maintenance_scan_fix_state_after()`). The answer redraws the list, the head, the Problems row and the Tools row's closed face.

## How does the Problems line fix?
- Its fix kind is `asks`: the box comes unticked; "Fix the selected" runs the same `pg_clean_up_delete()` (`pg_maintenance_scan_fix_one()`), "Fixed" only when no path stays. The confirm names the retired places, a folder with the count of the files it holds (`pg_clean_up_deleted_text()`), and that the rest of the list goes too.

Related: docs/memory/platform/clean-up-tool-file-list.md, docs/memory/ui/settings-maintenance-scan-pane.md, docs/memory/ui/settings-maintenance-scan-fix.md
