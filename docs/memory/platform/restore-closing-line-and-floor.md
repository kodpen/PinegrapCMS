---
name: restore-closing-line-and-floor
description: A new dump ends with a counted closing line, eleven tables are the floor of any restore, and a restore cut before its files is named on both screens (#21028, #21029)
module: backup_restore, backup
---

## What does the closing line of sql.sql promise?
- Every backup of the software starts with a note that says "This file ends with a line that says how many tables it holds" (`pg_backup_dump_note()`) and ends with `-- Pinegrap database backup ends: <n> tables` (`pg_backup_dump_closing()`). Both dump paths write it: `pg_backup_dump_database()`, and the part without tables in `pg_update_backup_dump_unit()` (automatic and update backups).
- A dump that announces the line and lacks it is cut, wherever it was cut. A dump that does not announce it (every version up to 2026.4.10) is never called cut for lacking it.
- `n` is counted in the file by the "Table structure" headings (`pg_backup_dump_tables()`), never by the library's info hook: the hook skips tables dumped without rows (`no-data`) and said 478 of 487.
- Fewer tables loaded than announced is refused before the swap: a hole in the middle of a file with both ends.

## Is an older own dump without "Dump completed" cut?
- Yes, that is proof and not only a warning: the library writes the line after everything else in every release (2021 dump, 2026.4.4, 2026.4.7, 2026.4.10), and a dump that failed half-way lacks it too.
- A whole 2026.4.10 backup restores without a question; the run shows a warning step that its version did not write how many tables it holds. Tried with a backup a real 2026.4.10 install made in its Backup Manager (302 tables).

## Which tables are the floor?
- `pg_restore_core_tables()`: config, user, page, folder, style, files, pregion, cregion, auto_dialogs, countries, currencies; config needs its row. Found by renaming each of the 487 tables away in turn and opening the home page and the panel (confirmed 1, 2026-12-25).
- Whatever is known about the end of the dump, a set without one of them is refused before the RENAME, and all missing ones are named.
- A table may join the list only when no migration creates it (a test checks), or an old backup would be refused.

## When is a restore called complete?
- After the swap `pg_restore_count_error()` counts the tables in the database against the ones loaded, with the empty ones made for an accepted loss, and against the announced number. Short of it the run stops with an error, and the site stays closed.

## What if the server stops after the swap, before the files are copied?
- Symptom: the site ran on the backup's database with its old files and no screen said so.
- The site answers 503 until tables and files are both in and counted, and the installation screen goes on from there; when it may be discarded: `restore-files-placement.md`.
- `pg_restore_unfinished()` names phase `swapped` too, also when only the last steps (settings, `config.php`) are left: then the site is open, and "Discard" only forgets the record.
- A `swapped` record of an earlier version (no `dump_announced` in it) is not offered: that site has been in use since, and finishing would put the backup's files over its own.

Related: docs/memory/platform/restore-cut-off-backup.md
