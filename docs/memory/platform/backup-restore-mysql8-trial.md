---
name: backup-restore-mysql8-trial
description: Trial of backup, restore, change of host, a 3.5 GB dump and a broken-off update on MySQL 8.0/8.4 and MariaDB - what stood, the row over max_allowed_packet (#21400), what is left
module: backup_restore
---

## What was walked, and on what?
- MySQL 8.0.46 and 8.4.13, MariaDB 10.11.20 and 11.8.10 at `max_allowed_packet` 16 MB; PHP 8.6 with `memory_limit` 128 MB (2026-12-26). Every table compared by row count and checksum, the schema with collations, every file by hash, 27 screens and pages opened.
- The site: starter content, orders, contacts, ERP, Workspace, Turkish and emoji text, files with Turkish, Japanese and emoji names.

## What stood?
- Backup Manager's folder and the nightly ZIP restored on the install screen: 495 tables and 397 files equal. Only `auth_tokens`, `config`, `cron_runs`, `dashboard_layout`, `log`, `perf_stats` and `user` differ, as they must. 13-14.5 s on MySQL, 5-6 s on MariaDB: MySQL 8 creates and renames tables slower.
- Change of host both ways (8.0 and MariaDB 10.11, 8.4 and MariaDB 11.8): equal. The schema has no generated columns, triggers, foreign keys or views.
- A 2026.4.10 backup restored and updated equals the site updated in place, except emoji: that release's dump writes them as `?` (#4563 mended it, the old backups stay so), and #21398.

## How does a large dump behave?
- 3.5 GB of `sql.sql`, two tables over 1.5 GB, texts of 1.2 to 6 MB. Peak memory of the PHP process 140 to 170 MB.
- Backup Manager 41 s in one request; the nightly ZIP 140 s, 1.0 GB.
- Restore: folder 137 s in 7 requests on MySQL, 109 s in 6 on MariaDB; ZIP 148 s in 7 requests on MySQL. All rows equal.

## What does a row over max_allowed_packet do?
- A text of quotes and line breaks doubles in the dump, so a row a site could save may not fit one packet on the way back (9 MB of quotes is an 18 MB row).
- The server ends the connection on it. The restore said the loaded part was removed, but its `pgr_new_` tables stayed, since the connection that drops them was gone (#21400).
- `pg_restore_packet_error()` now measures each statement against the server's limit before it is sent: the message names the table, the row's size and the setting, and the tables go. With the limit raised the same backup restores.

## What does the restore not notice?
- A file cut short in the backup's folder (1,000 bytes or empty) replaces the whole one on the site without a word; a file missing in the backup and on the site is not named. A missing one the site has is asked about.
- `files.size` cannot settle it: 49 of 307 rows of a healthy starter site differ from the disk.

## What of an update broken off in the middle?
- A 7,000-file package with a schema step, killed at three places on MySQL 8.0. While unpacking: nothing changed. While renaming (half of 1,400 files in place): the front page answered. In the schema step: the panel goes to the installer.
- After the second and the third the update's own backup brought every file back byte for byte, `pg_update_rollback()` called from the command line and the card on the installer. One empty folder of the new version stays.
- The same archive restored on the install screen put the rows back. A table the unfinished step had made stays: a restore drops only what the backup names. The next run of the step skips it.
- The update then ran to its end.

## What was not tried?
- Windows, a web server's own time limit, a real signed release, a dump over 4 GB, shared hosting without `information_schema` rights.

Tests: `tests/restore_packet_test.php`.

Related: docs/memory/platform/restore-cut-off-backup.md, docs/memory/platform/update-rollback-installer.md, docs/memory/platform/disk-full-restore-trial.md
