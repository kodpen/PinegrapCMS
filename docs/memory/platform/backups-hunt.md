---
name: backups-hunt
description: Third bug hunt of Backup Manager and Settings › Backups (2026-12-12), on the sandbox at 1,440 and 390 px, light and dark: six faults fixed, what read clean, what was left
module: backup, backup_cloud, backup_restore
---

## Which area was read?
- Backup Manager (`backups.php`) with no folder, an empty list, a row of every kind (archive, pre-update archive, folder, incomplete folder, 100-character name, starter dump), the bucket card unreachable and with three archives, a failed fetch, the Excel export, the details panel.
- Settings › Updates and maintenance › Backups: None, FTP, S3, Google Drive, a refused save, Save and test against a closed port. `auto_backup.php` and `pg_backup_run_auto()` read again.

## What did it fix?
- Details panel: its copy of a row's Delete posted without the confirmation (`ui/details-panel-rule.md`). Every list on the table driver had it.
- A refused save with S3 chosen showed S3 in the select but hid its fields, the ones marked in error: the restore's change was jQuery-only (`ui/settings-invalid-fields.md`).
- Save and test the connection: a destination that refused the test file was shown in the green "saved" box with a tick. It is a warning now, on the page and in the dialog (`settings_pane.php` carries warnings). The Storage card's failed test and its "no encryption key, not saved" are warnings too.
- Copies in the bucket at 390 px pushed the page 267 px sideways: the `.pg-card-table` had no `.table-responsive` wrapper.
- The Excel export wrote "Folder Incomplete name" in the Name column; it writes the bare name (`pg_list_cell_export(..., 'text', ...)`).

## What read clean?
- No PHP notice, script error or sideways scroll on either screen elsewhere; the long name is cut at 1,440 and read whole in the details panel; reserved, invalid and existing names answer with their sentence or the Replace question; a folder download names its zip; a failed bucket fetch says so and leaves nothing in `data/temp`; the fold line names the place and the last backup time.

## What was left?
- The export's Disk Usage column is text ("25,12 MB"), not a number.
- A failed backup step for an unwritable folder was not seen: the sandbox runs as root.
- The restore notice on Backup Manager was read, not seen (it needs a restore started on the installation screen, which is out of this hunt's reach).
