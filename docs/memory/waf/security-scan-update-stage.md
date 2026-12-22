---
name: security-scan-update-stage
description: Security Scan in the folder an update, repair or rollback unpacks into (data/temp/update_stage_<12 hex>): each PHP file judged by its place in the package and its content (#17601)
module: security_scan_files
---

## What went wrong?
- `pg_extract_archive()` unpacks the whole package into `data/temp/update_stage_<12 hex>` (`platform/update-replace-window.md`). While it was there, or after the server stopped half way, the file scan reported every PHP file in it as "A PHP file the release does not carry" (severity high): thousands of findings on a site nothing happened to (issue #17601).

## How is a file there judged now?
- The folder is walked, never skipped. `pg_security_stage_place()` gives the place in the package, only for a folder of exactly that name; any other name is judged as before.
- Root of `pinegrap/` and `includes/`: `pg_security_stage_in_reference()` wants the place in the release reference and the same content (`pg_security_file_matches()`: SHA-256 or git blob, line endings aside). The integrity check does not look there, so a place alone is not enough. The reference's `places` are therefore place => digest.
- `index.php`, `download_assistant.php`, `pinegrap/install/index.php`, `pinegrap/data/config(default).php` (`pg_security_stage_shipped_outside_reference()`): equal to the site's own copy; with no copy on the site they are only read for shell marks. A new PHP file the update package carries outside the reference goes into this list.
- Any other PHP file is `file_php_unknown`, or `file_php_retired` at a place of the Cleanup tool's list.
- A file moved away while the walk is there gives no finding.

## And without a reference?
- As in the software folder, root and `includes/` files are not judged (`security-scan-no-reference.md`), but they are read for shell marks. A half replaced site is usually in this state: its tree is more than 10 files off.
- So no shipped PHP file may hold a shell mark; `pg_security_shell_marks()` writes its names in two parts for that. `tests/security_scan_update_stage_test.php` fails when one does.
- A refused reference closes the open unknown and retired findings there, never the shell marks (`pg_security_files_unjudgeable_ids()`).

## What is still reported on a healthy site?
- An update to another build, stopped before its files are placed: the reference is the installed build's, so the package's new and changed PHP files are findings until the folder goes; the unchanged ones are not. The package's own file list is not at hand, and the package cannot vouch for itself.

## Which other folders does the updater leave?
- `rollback_<14 digits>_<8 hex>` and `update_backup_<id>` hold archives and JSON, no PHP file; a rollback unpacks into an `update_stage_` folder too. A file set aside next to its target ends in `.pg-replace-<8 hex>`, not a PHP name. None gives a finding.
