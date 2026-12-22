---
name: backup-cloud-folder-new-hostname
description: Backups card, cloud destinations: the warning when a new Hostname starts a new backup folder, its two buttons, the kept folder names, the Site Log line
module: backup_cloud, backup, maintenance_settings_fold
---

## What happens to the cloud folder when the Hostname changes?
- With the "Folder" box empty, the folder is named after the Hostname on every run (`pg_backup_cloud_folder_segments()`), so the next backup goes to a new folder. The retention reads only the folder in use: the old backups are no longer pruned (issue #17989, PR #18012).
- The site does not follow the old folder by itself and never deletes from it. The Backups card says it and the person chooses.
- Architect (2026-12-22): "the screen says it; the folder does not change by itself and nothing is deleted by itself", because a copy of a site carries the same account: its old folder belongs to the other site, and following it would prune that site's backups.

## Which names are kept, and when do they change?
- Beside `connection_id` and `folder` in the destination's own settings (`config.backup_remote_settings`, no column): `known_folder` and `sent_folder`, filled only while the box is empty.
- `sent_folder` is the folder of the last backup that arrived; every sent backup moves it. A change of it writes the one Site Log line.
- `known_folder` is the folder the person knows. The first sent backup sets it; after that only "Continue with the new folder" does, so the warning stays after backups have gone to the new folder.
- A site without the names (before the first backup sent by this version) shows no warning. Another account chosen in "Account" clears both: the old folder is not in that account.
- "Save and test the connection" sends no backup and changes neither.

## Where is the rule?
- `includes/fn/backup_cloud.php`, pure and the same for Google Drive, OneDrive and Dropbox: `pg_backup_cloud_folder_change()` (the warning's two names, or null), `pg_backup_cloud_folder_sent()` (after a sent backup), `pg_backup_cloud_folder_saved()` (what a save of the card keeps).
- `pg_backup_cloud_folder_record()` stores the names after a run. It reads the row again and writes only where the settings are still the ones it read: a send takes minutes, and a save made meanwhile wins.

## How does the card behave?
- The warning shows for the saved destination only, while its box is empty; the folded Backups row carries the pill "New folder".
- "Use the old folder" only fills the box; the person saves. "Continue with the new folder" saves the category, as "Save and test the connection" does, and posts the name it showed: a Hostname changed meanwhile keeps the warning.

Tests: `tests/backup_cloud_folder_test.php`.
