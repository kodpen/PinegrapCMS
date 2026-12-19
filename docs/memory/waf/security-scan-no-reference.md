---
name: security-scan-no-reference
description: Security Scan file pass without the release reference: which findings it still closes (file gone from disk), the run line's note, why Clean Up keeps hash_reference_github.json (#14216)
module: security_scan_files
---

## What went wrong before #14216?
- Clean Up swept `data/temp/hash_reference_github.json`, the cached release tree the scan judges `file_php_unknown`, `file_php_retired` and `file_shell_mark` by. The Scan now after Clean Up had no reference and closed none of them, so the files Clean Up just deleted stayed listed, each with a Quarantine button, until the hourly integrity check fetched the tree again.

## What does a pass without the reference close now?
- `pg_security_files_judged_kinds('')` still leaves the three kinds out of the general close: a file still on disk cannot be judged without the reference and keeps its finding.
- `pg_security_files_close()` then closes an open or ignored row of those kinds, not seen in this run, whose file is gone (`pg_security_files_gone_ids()`, `pg_security_place_on_disk()`). A place under an unread folder, a place that maps to no file, or a file in a folder that cannot be read counts as still there.
- Clean Up keeps `hash_reference_github.json` (`pg_clean_up_temp_keep()`), so the next pass normally has the reference anyway.
- A working copy without a stamped local reference, or a tree more than 10 files off the disk, also runs this path (#16601, `security-scan-build-reference.md`).

## What does the Security Scan row say?
- When the last finished file pass had no reference (`pg_security_files_unjudged()`: `last_finished` set, `last_reference` empty), the run line adds "The release reference was not available, so unknown and retired PHP files still on disk were not checked again." (`pg_security_files_unjudged_text()`). Callers pass `pg_security_files_last_unjudged()`: the Firewall and HTTPS settings row and the Scan now answer (`includes/panel/security.php`).

Tests: `tests/security_scan_files_test.php`, `tests/security_scan_section_test.php`, `tests/clean_up_list_test.php`.
