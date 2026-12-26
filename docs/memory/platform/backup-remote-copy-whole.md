---
name: backup-remote-copy-whole
description: Backups card, remote copy: when a copy on FTP, S3-compatible storage, Google Drive, OneDrive or Dropbox counts as sent - what proves that it arrived whole, and what a short copy does
module: backup, backup_cloud
---

## When does a remote backup copy count as sent?
- When the destination holds as many bytes as the file here, wherever it tells that. Before #21700 `pg_backup_ftp_put()` believed the transfer's answer: a server that kept 5 of 17 bytes and answered 226 was recorded as sent, and the short file took the older one's place.
- `pg_backup_copy_whole($size, $there)` (pure) decides: true, false, or null when they cannot be compared (no answer, or a size 32-bit PHP cannot count). Only false fails a copy.

## What proves it at each destination?
- FTP: `ftp_size()` of the `.part`, before the older file is deleted and the `.part` renamed. PHP switches to binary mode for it by itself, as some servers refuse SIZE in ASCII mode.
- S3-compatible: the signed SHA-256 of the body, of the whole file or of each part (16 MB); a service that follows Signature Version 4 refuses other bytes, and the completion names every part. No request added.
- Google Drive and OneDrive: each part carries `Content-Range` with the total; the service answers 200/201 only once it has every byte, else 308 or 202 with what it has, and the sending goes on from there. No request added.
- Dropbox: the offset of a part proves the ones before it, nothing proved the last part or a file sent in one request. The `size` in the answer is compared; an answer without one counts as sent.

## What does a short copy do?
- FTP: the `.part` is deleted, the older file of that name stays. Dropbox has overwritten it by then (its own version history keeps it).
- The error "The copy of … did not arrive whole: the file has … bytes, the copy …" goes the way of every failed copy: `pg_backup_remote_record()`, Site Log, alert `backup_remote_failed`, the Backups card. The next automatic backup sends again. Nothing is pruned at the destination: `pg_backup_run_remote()` prunes only after a copy that is `ok`.
- "Save and test the connection" sends its small file the same way and shows the same sentence.
- An `ftp_put()` that failed (a full disk answers 552) deletes its `.part` too; before, it stayed there and took the room left.

## What when the FTP server does not know SIZE, or the host disabled ftp_size()?
- The copy counts as sent, with `'unchecked' => true` in the result. The test's notice then says that this server does not tell sizes, so a copy cut short is not noticed.
- The Backups card says "The last remote copy was sent …", never "checked": there is no column that keeps whether it was compared.

## What was tried?
- vsftpd and pyftpdlib on a full 1 MB disk: both answer with an error and leave a 1 MB `.part`. The short copy with 226 came from a server made for it; neither of the two did it. (confirmed 1, 2026-12-26)
- The Drive, OneDrive, Dropbox and S3 lines were read in the code and rest on what each service documents; no real account was tried.
- Tests: `tests/backup_remote_copy_whole_test.php` (a small FTP server in a PHP process), `tests/backup_remote_waits_test.php`.

Related: docs/memory/platform/backup-object-storage.md, docs/memory/platform/backup-file-list.md, docs/memory/platform/auto-backup-resume.md
