---
name: backup-download-disk-full
description: Backup Manager Download and File Manager Zip of a folder backup on a full disk: the page says the disk is full, what is needed and free, and how the cause is told
module: backup
---

## What does Download say when the disk is full?
- "The server's disk is full, so the archive could not be made", then how much it may need and how much is free, and that the backup is unchanged. The File Manager's Zip says the same (#21215). Before, both said only that the ZIP creation failed.
- No broken file goes out: `ZipArchive` writes to a file of its own beside the target and renames it at `close()`, so a failed one leaves nothing and an earlier download archive stays.

## How is a full disk told from another failure?
- By the system's reason in the warning of `ZipArchive::close()` ("No space left on device", "Disk quota exceeded"), caught with an error handler of its own around that one call. `pg_backup_zip_disk_message()` (`includes/fn/backup.php`, pure) makes the sentence; any other failure keeps the old one.
- What is needed is the size of the backup's files before they are packed, so it is written "up to". The try is not refused beforehand on that figure: a dump packs to a fraction of its size.
- The figures are left out when the free space is not known, or when it is larger than what is needed (a quota).

Related: docs/memory/platform/backup-folder-download-zip.md, docs/memory/platform/disk-full-backup-hunt.md
