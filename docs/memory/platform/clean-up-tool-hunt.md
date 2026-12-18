---
name: clean-up-tool-hunt
description: Bug hunt of the Clean Up tool's deletions (2026-12-18): what was fixed, what read clean, what was left
module: clean_up_tool
---

## What was hunted?
- `includes/fn/clean_up_tool.php`, `pg_clean_up_file_list()`, `pg_clean_up_temp_keep()`, `pg_clean_up_delete_path()` (`includes/fn/files.php`), `api.php` `clean_up_run` (`includes/panel/security.php`), Fix the selected's `clean_up` and the list's script in `assets/js/backend.src.js`.
