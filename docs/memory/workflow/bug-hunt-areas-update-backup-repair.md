---
name: bug-hunt-areas-update-backup-repair
description: Bug hunt of the backup taken before an update and before a repair, and the Repair Software rollback (architect, 2026-12-01, area 5): two faults fixed in PR #12622, one bug issue (#12631)
---

## Which area was read?
- Architect (2026-12-01, agent channel, area 5): the backup taken before a software update and before a repair, and the rollback on Repair Software.
- Code: `includes/fn/update.php` (`pg_extract_archive()`, `pg_update_backup_*`, `pg_update_rollback()`), `includes/panel/software.php` (backup, replace, rollback steps), `software_repair.php`, `software_update.php`, `pg_require_current_schema()`, the installer's backup list. Tests: `update_backup`, `update_extract_entry`, `software_repair`, `update_build`, `vendor_update_steps`, `backup_restore`.

## What was fixed (PR #12622)?
- `pg_extract_archive()` deleted each read-only file during its check, so a later blocked entry stopped the update, repair or rollback with those files already gone. The removal now waits and goes all or none (`pg_extract_archive_clear()`).
- A second repair the same day reused the archive taken before the first one, so its rollback put back the files from before the first repair. The record now carries `replaced`, set by the replace step; only a retry after an unfinished replace reuses.

## What became an issue?
- #12631: an update whose upgrade fails cannot be rolled back. Every panel page goes to the installer (`pg_require_current_schema()`), so Repair Software and `software_rollback` are out of reach. It needs a decision (rollback on the installer, or the gate letting the rollback through) and touches `install/index.php` (PR #12603).

## What read clean?
- Archive names and their gate, the hash record and its check, retention by recorded time, the private copy the rollback hashes and reads, manifest names through `pg_update_safe_entry()`, the build file restore, `config.version` set back only when the database's is newer.
- Rights (rollback admin, update manager, repair admin), CSRF tokens, the hosted refusal; the backup built in `data/temp` and moved in whole; unreadable files fail the step; the installer restores only `sql.sql` of a pre-update archive.

## What was noted and left?
- A rollback to an older archive than the newest leaves the later update's added files; a rollback leaves emptied folders; the reuse path does not hash the archive (the rollback does); `download_assistant.php` updates with no backup. Rare, or outside the area's behaviour.
