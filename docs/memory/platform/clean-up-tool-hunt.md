---
name: clean-up-tool-hunt
description: Bug hunt of the Clean Up tool's deletions (2026-12-18, #16241): a running job's files, fresh orphans, the list that changed after it was shown; what read clean, what was left
module: clean_up_tool
---

## What was hunted?
- `includes/fn/clean_up_tool.php`, `pg_clean_up_file_list()`, `pg_clean_up_temp_keep()`, `pg_clean_up_delete_path()` (`includes/fn/files.php`), `api.php` `clean_up_run` (`includes/panel/security.php`), Fix the selected's `clean_up` and the list's script in `assets/js/backend.src.js`. Test: `tests/clean_up_safety_test.php`.

## What was fixed?
- A running job's files in `data/temp` (restore, backup, import, staged update, a whole-file write's `.tmp`) were swept mid-run: anything touched in the last day is kept now (`platform/clean-up-tool-file-list.md`).
- `data/files`: an image save's or picture translation's `.tmp` and an upload before its row were orphans; a folder with a dot was deleted as a file; a file a row names in another case was an orphan on a case-insensitive disk.
- The run deleted what was there at the click, not what the list showed: the list's key now has to match (`ui/settings-maintenance-scan-clean-up.md`).
- A failed DELETE of the expired payment records reported success.

## What read clean?
- The role (Manager and above, `pg_panel_security_scan_user()`), POST and token on `clean_up_run` and `maintenance_scan_fix`; the scan lock against a second run or a Fix the selected; links in `pg_clean_up_delete_path()` unlinked, never followed; a path that stays named and not counted.

## What was left?
- A retired folder (`assets/templates`, `layouts`, `files`, ...) was one row, so a custom file a site put inside went with it unseen. Answered after the hunt: a folder's row now shows the files it holds (`platform/clean-up-tool-folder-files.md`).
- The `../` entries (`../terminal.php`, `../error_log`) reach the web root above the software folder by design.
