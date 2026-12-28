---
name: backup-full-disk-doors
description: Taking a backup on a full disk: the Backup button, the automatic backup (log, bell, e-mail), the backups before an update and before the version's steps say so; how the cause outlives the clean-up
module: backup_full_disk, backup_auto, update
---

## What is said when a backup does not fit?
- What became of it ("The backup was not made and nothing half-made was kept.", or that the earlier one is still there), then the sentence of `pg_disk_full_message()` (`backup-download-disk-full.md`): how much may be needed and how much is free (#21215).
- Backup Manager: every step of Backup. The automatic backup: the site log, the bell and the alert e-mail read the same `pg_backup_last_error()`. Before an update: `pg_update_backup_create()`. Before the version's steps: `install_backup_database()`. An archive brought from the bucket: `pg_backup_s3_fetch()`.
- Before: "the server refused a folder of that name", "sql.sql could not be written to disk" or the dump library's English line, in any language of the panel.

## How does the cause outlive the clean-up?
- The space is back once the half-made file is gone. So the writer calls `pg_backup_full_disk_look($folder)` before it removes it, and the door asks `pg_backup_full_disk_text($needed, $result)` afterwards: the free space it names is what the next try has.
- A short `fwrite()` names no reason and leaves `error_get_last()` empty, so the look writes 64 KB as a trial; this meets a quota too. (confirmed 1, 2026-12-26)
- An error of the database server is not read as this disk's: it may have another one.

## Where is the code?
- `includes/fn/backup_full_disk.php`, required at the place that failed and never by `functions.php`: the load of a request did not grow.

## How is the need worked out?
- `pg_backup_needed_bytes()`: the dump, and the larger of its second copy and the site's files. A dump not written yet counts as twice the tables' rows, without the 16 KB page an empty InnoDB table takes. Sandbox: 26.4 MB said, 25.7 MB taken. (confirmed 1, 2026-12-26)
- Before an update the saved files count unpacked, though they pack to about a third: "up to" is generous there.

Tests: `tests/backup_full_disk_test.php`.

Related: docs/memory/platform/backup-download-disk-full.md, docs/memory/platform/disk-full-backup-hunt.md
