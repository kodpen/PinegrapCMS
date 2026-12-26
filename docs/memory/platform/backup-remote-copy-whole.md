---
name: backup-remote-copy-whole
description: Backups card, remote copy: when a copy on FTP, S3-compatible storage, Google Drive, OneDrive or Dropbox counts as sent - what proves that it arrived whole, and what a short copy does
module: backup, backup_cloud
---

## When does a remote backup copy count as sent?
- When the destination holds the whole file, as far as it can tell. A transfer's own answer is not enough: an FTP server on a full disk or a quota can keep a short file and still answer 226.

Related: docs/memory/platform/backup-object-storage.md, docs/memory/platform/backup-file-list.md
