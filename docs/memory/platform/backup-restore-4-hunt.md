---
name: backup-restore-4-hunt
description: Fourth bug hunt of backup and restore (2026-12-18): the installer's restore run and its backup upload; four faults fixed, what read clean, what was left
module: backup, backup_restore, install_first_day
---

## Which area was read?
- The restore part of `install/index.php` that the earlier hunts left (`backup-restore-2-hunt.md`): the run from the lock to config.php, the swap, the folders' placement, the backup upload (`process_install_backup_upload()`), the backup list.
- `includes/fn/backup_restore.php` whole, `pg_backup_dump_database()` and the Mysqldump settings, `pg_backup_run_auto()`, `pg_backup_run_zip()`, `pg_backup_run_folder()`, the week names and retention, the `software_backup` panel action, Backup Manager's download and delete.

## What did it fix?
- A restored backup had its addresses replaced by the administrator's and every row's times (submitted forms' too) set to the restore's, and got a new encryption key: `restore-keeps-site-state.md`.
- The installation screen's upload (`backup-upload-extraction.md`) took the last `<folder>/sql.sql` it met, so an archive whose `files/` held a site file named `sql.sql` restored that file as the database. It now asks `pg_restore_archive_root()`, as the archive restore does: `sql.sql` at the top wins, else the first single folder.

## What read clean?
- The statement reader (comments, executable comments, the line-end split, which holds as both dump writers escape line breaks), the recovery of a killed step, the session replay, LOCK/UNLOCK, the version refusal, the one-rename swap and the system tables it drops.
- The extraction resume and checksums, the archive copy's size cap, the dump's write behind the note, the zip run in `data/temp` with its rename, the automatic name around New Year.

## What was left?
- `pg_backup_run_folder()` (servers without ZipArchive): a dump that fails leaves the week's folder marked as being written, though its earlier dump is untouched, so it is listed incomplete and cannot be restored until the next run succeeds.
- A backup restored on another server keeps no key that opens its sealed values; a backup does not carry config.php.
