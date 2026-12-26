---
name: restore-files-placement
description: How a restore brings files/ and layouts/: copied beside the site's before the load, moved right after the swap while the site answers 503, counted, and only then the old side goes
module: backup_restore
---

## In which order does a restore replace a site?
- `pg_restore_copy_step()` (phase `copy`, 20 s steps): the backup's files are brought next to the site's, each copy's size checked, and counted (`staged`). An archive was extracted there before. Then the dump is loaded.
- `pg_restore_swap()`: the note `data/temp/restore_swap` closes the site, then one `RENAME TABLE` moves the site's tables to `pgr_old_` and the loaded ones into place. A rename that fails opens the site again.
- `pg_restore_place_folder()`: the site's files move to `<stage>.old`, then the backup's into place. `<stage>.moving` says the second half has begun, so a killed request goes on at the right half. A staged file that went missing is copied from the backup folder again.
- A file cut short or missing in the backup never replaces the site's (`backup-file-list.md`).
- The files are counted against the backup. Only when both folders are whole the note goes, then the old files and tables.

## Where do the files wait?
- `pg_restore_stage_path()`: `data/temp/restore_<id>/<folder>`; when the site's folder is on another file system, `.restore_<id>` inside that folder. The move is a rename either way.
- Subfolders of either folder are left alone.

## What does a visitor see in between?
- 503 from `pg_db_guard_check()` (`includes/db_guard.php`, called by `init.php` and `router.php`), pictures too. On a sandbox with 487 tables and 407 files: 3.1 s on MariaDB 10.11, 0.7 s on MySQL 8.0. (confirmed 1, 2026-12-25)
- A restore that stops there leaves the site closed and says so. "Try again", or choosing the same backup, goes on. It can be discarded only when a file of the backup is nowhere any more (`pg_restore_lost_files()`); the button asks first, the old side goes for good, `data/backups` is not touched, and the site stays closed until a backup is restored.

## How much room does it need?
- All of the backup's files plus 16 MB beside the site's own, on each disk that takes them (an archive: its content plus 64 MB in `data/`). Too little stops before the load, with both figures and two ways out: make room, or restore on an empty installation.
- Over a database without a site (`fresh`) nothing is copied twice and the site is not closed: the files go straight in place.

## Why?
- The files used to be placed after the swap from the backup folder: a full disk left the backup's database with the old files, or with about 340 of 407 files missing, and "The installation is complete" (`disk-full-restore-trial.md`).
- Architect (2026-12-25): no mixed site is ever served, "complete" is said only after a count, and tight disks get no second way.
- Tests: `tests/restore_place_folder_test.php`.
