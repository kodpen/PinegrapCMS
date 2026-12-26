---
name: backup-file-list
description: A folder backup ends with file-list.txt (name and size of each file, own count); the restore names files cut short, missing or a cut list, asks first, and keeps the site's own
module: backup_file_list
---

## What is in the list?
- `file-list.txt` beside `sql.sql`, text: `Pinegrap backup file list 1`, then `<bytes> files/<name>` and `<bytes> layouts/<name>`, then `End of list: <n> files`. `%`, CR and LF of a name are written `%25`, `%0D`, `%0A`. `sql.sql` is not in it, it has its own closing line (`restore-closing-line-and-floor.md`).
- The first line's number is the format's version, so a checksum can join later. A version this software does not know is not checked.
- Not a dotfile: programs that copy a folder over FTP may leave those out.

## Who writes it?
- `pg_backup_folder_finish()`, for Backup Manager and for the automatic folder backup alike, while the "still being written" marker is there. A finished folder never gets a new list: it would name what a damaged backup has left. A list that cannot be written makes the backup fail as any other file does.
- Automatic ZIPs have none: a ZIP has a checksum for each file. A ZIP made of a backup folder holds the list and is checked the same.

## What does the restore do with it?
- `pg_backup_file_list_damage()`, called by `pg_restore_report()` in phase `loaded`, before the swap: files shorter than listed, files not there, and a list whose last line or count is wrong. The lines before the cut are still used.
- Any of them asks "This backup is not whole. Do you want to restore it?", also over an empty database. Stop leaves the site as it was, only the Site Log gains a line.
- "Restore it anyway": a file the site has stays, whatever its size, and is named; one the site does not have is put in short and named; one that is nowhere is named. `pg_restore_place_folder()` takes the kept names.
- The result shows them in a warning under the green line (20 names a kind), the run's list and the Site Log up to 200. For `files/.htaccess` and `layouts/.htaccess`, which the update package holds, it says that Repair Software brings the right ones.
- A backup without a list behaves as before, and no screen says it was checked.

## What does it not see?
- A file longer than listed, or of the right length with other bytes: name and size only.
- The remote copy is compared by size when it is sent, not later: `backup-remote-copy-whole.md`.

## Why?
- A folder copied to another server with one file cut short was restored as whole: the short file took the place of the site's good one and the result said complete.
- Tests: `tests/backup_file_list_test.php`. Tried on MySQL 8.0 (2026-12-26) with a cut file in the first, a middle and the last place, a missing one, a cut list, an older backup, an empty database and a ZIP of the folder.

Related: docs/memory/platform/restore-cut-off-backup.md, docs/memory/platform/restore-files-placement.md
