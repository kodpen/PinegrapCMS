---
name: disk-full-restore-trial
description: A restore tried on a full disk at every step (2026-12-25, MariaDB 10.11, MySQL 8.0): what the site is, what the screen says, what stays behind, what each server does when its disk is full
module: backup_restore
---

## What happens to the site when the disk runs full during a restore?
- Before the swap (files copied or extracted, dump loading, the RENAME itself): the restore stops and the old site stays as it was, its tables compared by checksum. (confirmed 1, 2026-12-25)
- After the swap: the files only move and the record is written into the room it has (`pg_restore_state_write()`). With 0 bytes free even a folder may be unable to take another name: the restore stops, the site answers 503, and "Try again" finishes it once there is room. (confirmed 1, 2026-12-25)
- During the version steps of an older backup: the run stops at that version, the site is closed, "Try again" goes on from there.
- The web server or the database server killed while the disk is full: the old site stands, a new try ends well.

## What does a full disk do to MariaDB 10.11?
- No table can be dropped at 0 bytes free ("Error writing file './ddl_recovery.log'"), not even an empty one: what was loaded stays and keeps the disk full. The screen says how many tables stayed; the next restore drops them first. (confirmed 1, 2026-12-25)
- After the swap a DROP can wait for a metadata lock until `lock_wait_timeout`: 487 tables waited 60 s each. `pg_restore_drop_prefixed()` waits 10 s and stops at the first table that cannot go; the old tables are tried once more at the end, and a warning step names what is left.

## What does a full disk do to MySQL 8.0?
- A table that does not fit answers "The table … is full", the RENAME "Failed to set SDI …" or "Error on rename of … (errno: 168 …)": none names the disk. `pg_restore_disk_error()` knows these words.
- With the binary log on (the default) a commit waits until there is room: signing in and the version steps give no answer until then, restore or not. It goes on by itself about a minute after room is made.

## What does the upgrade screen say on a full disk?
- First that the disk, or the space the hosting gives the database, is most likely full, that nothing is lost and that the upgrade goes on from this version once there is room; then the server's own words (`install_describe_error()`). MariaDB names it "No more room in record file" (135) for a table it cannot make, which told an administrator nothing. (#22842)
- While the server waits for room and gives no answer, a notice beside the run names the disk (#23588): `install-upgrade-standing-still.md`.

## What was wrong beside the files' placement?
- "Try again" never tried: the form still held the messages that had stopped it. Each post now starts without them (`unmark_errors()` in `install/index.php`).
- A full database disk was shown as an error for the software provider, and "the part that was loaded has been removed" was said while 327 tables stayed.
- The site's tables the backup lacks were dropped one by one after the swap; they now move aside in the same RENAME.

## What is left?
- With the database server down the installer says to remove all content from `config.php`, which holds the encryption key.
- `pgr_old_` or `pgr_new_` tables that could not be dropped wait for the next restore; nothing else removes them.
- Not tried: MySQL 8.4, a hosting quota (`disk_free_space()` does not see it), one disk for site and database.

Related: docs/memory/platform/restore-files-placement.md, docs/memory/platform/disk-full-backup-hunt.md
