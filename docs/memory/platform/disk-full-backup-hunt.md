---
name: disk-full-backup-hunt
description: Second full-disk hunt (2026-12-22, #18221): backup, restore, update backup, archive extraction and the exports; what was wrong, what is right, what is left
module: backup, backup_restore, update
---

## What was wrong and is fixed?
- Installer: config.php was written straight over the old one and its result was not read, so a full `data/` ended in "installed" with a cut-off or empty config.php. It goes through `pg_write_config_file()` now and a failure stops the run; Try again goes on from there. Server rules that do not fit are a warning step.
- Restore: its steps went on when `data/temp` could not take their progress file, so a killed request could not know where it was. The restore now stops before it loads, extracts or swaps anything, and the installer gives the reason as it is (`pg_restore_state_error()`), not as a MySQL error.
- Create or Update Backup under an existing name, and the weekly folder backup, wrote over the earlier backup: a full disk left neither.
- The dump's plain writer (`CompressNone::write()` in `mysqldump.php`) took a short `fwrite()` for a good one.
- A finished archive moved from `data/temp` with `rename()`: across file systems that is a copy onto the target, so a full `data/backups` cut the week's good archive.
- File Manager: Extract on a backup archive counted unwritten files as skipped and said success; Zip did not read `ZipArchive::close()`.
- The Paraşüt order export marked its orders as exported before the file existed, so they never came up again.

## How is an existing backup replaced?
- `pg_backup_folder_target($folder, true)`: a finished backup stays and the new one is written to `data/backups/.<name>.new`; `pg_backup_folder_finish()` swaps them (`.old` in between). The disk needs room for both for that time.
- `pg_backup_move_in($file, $target)`: moves to `.<name>.part`, compares the size, then renames.
- `pg_backup_folder_sweep()` clears such leftovers after a day and puts back an `.old` whose place is empty. No list shows a dotted entry.

## What does the operating system do?
- `ZipArchive` writes at `close()`: `addFile()` and `addFromString()` answering true says nothing about the disk.
- An empty config.php is read as none: the site answers 500 and the installation screen opens.
- dompdf with a full `data/cache/dompdf` throws an `Error`; a cut-off PDF is never sent. Each try leaves an empty `cpdf_subset_*` file in that folder.

## What was read and is right?
- The update download, its unpacking (`pg_extract_archive()`), the update backup's units, the archive copy, the installer's backup upload. The restore was tried on a full disk later: `disk-full-restore-trial.md`.
- The Word, PowerPoint, Excel, notes and product exports: each checks `close()` or its last write.

## What is left?
- Site Migration says a design file that did not fit "already uses" its name: #18225.

Related: docs/memory/platform/backup-full-disk-doors.md, docs/memory/platform/disk-full-hunt.md, docs/memory/platform/backup-restore-4-hunt.md
