---
name: update-backup-rollback
description: Backup a software update or repair writes before replacing files (pre-update-*.zip) and the rollback on Repair Software: contents, hash record, effect on files and config.version
---

## What does an update write before it replaces the files?
- A fourth step, `backup`, between `download` and `replace` of the `software_update` panel action (update screen and Repair Software). `pg_update_backup_create()` (`includes/fn/update.php`) writes `data/backups/pre-update-<version>-<YmdHis>.zip`, a unit per call (`update-backup-resumable.md`).
- It holds `sql.sql` (dump settings of `pg_backup_dump_settings()`), `software.zip` (the files the package overwrites, as they are, under the package's names relative to the web root) and `manifest.json` (`pg_update_backup_manifest()`: version, `build`, `git_ref` of `data/update_build.json`, '' for none; package; files the update adds).
- Retention (`pg_update_backup_prune_list()`): recorded archives only, by recorded time, three newest plus the one just written plus the newest of each version. PR #544.

- A retry with the same package within a day reuses its archive only while that package's replace never finished (`pg_update_backup_reusable()`; the record keeps the package's SHA-256 and `replaced`, set by the replace step): a new backup after a part-way replace would save a mix, but a second repair backs up what is installed now (the first archive's rollback would put back the files from before the first one).
- A failed backup stops the update before anything is replaced, with a message naming the setting. `update_backup` (config, 2026.11.0 step 11.0.6, default 1; Settings › Updates and maintenance › Update Channel) turns it off.

## How is it rolled back?
- Repair Software (administrators) lists the archives (`pg_update_backup_list()`); action `software_rollback` → `pg_update_rollback()`: the archive is copied to a private folder and only the copy is hashed and read (a manager could swap the file between check and read), `software.zip` is copied out with its archive checksum checked (`pg_restore_archive_copy()`), written with `pg_extract_archive()` (the update's own verified extraction), the files the update added are deleted (manifest names through `pg_update_safe_entry()`), the bytecode cache is cleared (`pg_update_clear_opcache()`, shared with the replace step), status/integrity/schema caches are dropped and `config.version` is set back to the archive's version when it is newer; `pg_update_build_restore()` writes the archive's build file back, or deletes it when the archive names no build (stable install, archive older than the field) (`update-beta-builds.md`).
- The database is not touched: newer columns stay and the older code ignores them; the next update reruns those steps (idempotent). To put the database back too, restore the same archive on the installation screen: it holds `sql.sql` and no `files/`/`layouts/`, so the installer keeps the site's files. That loses everything written since the update; both screens say so.

## Why a record outside the backup folder?
- Managers can upload into `data/backups`, and a rollback replaces executable code. Only an archive this site made is used: its SHA-256 is written to `data/update_backups.json` at creation and compared before anything is extracted. An unrecorded or changed archive is listed but refused (it can still be restored as a database backup).

## Where is the rollback, and why not on the update screen?
- The Software Update screen opens only while an update is pending; Repair Software is admin-only and already writes code over the software.

## How was it tested?
- `tests/update_backup_test.php` (also the resumable state, `update-backup-resumable.md`); sandbox with a fake package: backup, replace, rollback refused for a bad name, an unrecorded or changed archive; the real rollback restored the files byte for byte, deleted the added one and set `config.version` back.

Related: docs/memory/platform/update-backup-resumable.md
