---
name: bug-hunt-areas-backup-restore-2
description: Second bug hunt of backup and restore (2026-12-01): the cloud destinations, the Backups card's save and test, the schedule, the restore's load and extract steps; two faults fixed, what read clean
module: backup, backup_cloud, backup_restore
---

## Which area was read?
- What hunt 24 (`bug-hunt-areas-backup-restore.md`) and #12622 (`bug-hunt-areas-update-backup-repair.md`) left: `includes/fn/backup_cloud.php` whole (Drive, OneDrive, Dropbox upload, listing, prune), the FTP and S3 put, the S3 prune, archive listing and fetch.
- The Backups card (`includes/settings/maintenance.php`, `maintenance.save.php`, Save and test), `auto_backup.php` with its job entry in `includes/fn/cron.php`, `pg_backup_run_auto()`, `pg_backup_run_zip()`, `pg_backup_run_folder()`.
- The restore's statement reading (`pg_restore_statement_start()`, `pg_restore_classify()`, `pg_restore_run_statement()`, `pg_restore_step()`), `pg_restore_extract_step()`, the archive read and copy, the File Manager's backup handlers (`includes/explorer/handle_backups.php`).
- Not read: the restore part of `install/index.php` (the installer's open steps hold it).

## What did it fix?
- A save that changed the remote destination cleared the old one's error but kept `backup_remote_sent_at`, so the Backups card said "The last remote copy was sent 3 days ago." about a new Google Drive that had no copy. The save's columns are now `pg_backup_settings_sql()`, which also sets the time back to 0 for a changed destination.
- Backup Manager at 1,440 px: the list cuts a long name with an ellipsis, and the Folder/Archive and Incomplete marks printed after it were cut too, so an incomplete backup showed no reason for its missing Download button. The marks now stand before the name (`backups.php`).
- Duplicate on a backup in the File Manager answered "The name was changed."; it now says "<name> was copied as <copy>.".

## What read clean?
- On the sandbox, light and dark, 1,440 and 390 px: Backup Manager with an archive, the starter dumps and an incomplete folder, its bucket card with an error, Settings › Updates and maintenance › Backups with an S3 error. No PHP notice, no script error, no sideways scroll.
- Cloud: the chunk size (10 MB, a multiple of Drive's 256 KB and Graph's 320 KB), resumable offsets from Drive's Range and Graph's nextExpectedRanges, the Graph parts sent without the token, Dropbox's one-request and session upload, the folder rules, the default folder from the host name, the 404/409 "no folder yet" answers, the prune asking `pg_backup_is_auto_name()` again before each delete.
- S3: listing by the `auto_backup_` start below the prefix, names with "/" never pruned, the fetch built in `data/temp` and checked before the rename.
- The schedule: the dispatcher runs `auto_backup.php` weekly, the script writes at most one backup a day under the lock; Save and test sends a fixed name and only shows a notice.
- Restore: executable comments, MariaDB's sandbox line, LOCK/UNLOCK, partition clauses taken off on a server without partitions, the extract resuming a file from the byte the state recorded with the checksum over the whole file.

## What was noted and left?
- Backup Manager's folder delete (`backups.php`) follows a link inside the folder with `getRealPath()`; backups hold no links, as the copies take regular files only.
- The File Manager may rename a backup to an `auto_backup_…` name, which the retention then deletes, and its Zip writes `<folder>.zip` over a file of that name. Rare, left.
- Save and test does not clear a recorded failure; the next automatic run does.
