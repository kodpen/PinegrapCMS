---
name: update-backup-rollback
description: Backup a software update or repair writes before replacing files (pre-update-*.zip) and the rollback on Repair Software: contents, hash record, effect on files and config.version
---

## What does an update write before it replaces the files?
- A fourth step, `backup`, between `download` and `replace` of the `software_update` panel action (update screen and Repair Software). `pg_update_backup_create()` (`includes/fn/update.php`) writes `data/backups/pre-update-<version>-<YmdHis>.zip`, a unit per call (`update-backup-resumable.md`).
- It holds `sql.sql` (dump settings of `pg_backup_dump_settings()`), `software.zip` (the files the package overwrites and the ones it retires, under the package's names) and `manifest.json` (`pg_update_backup_manifest()`: version, `build`, `git_ref` of `data/update_build.json`, '' for none; package; files the update adds).
- Retired files (`pg_update_backup_retired()`): in the cached release tree of the running build (`hash_reference_github.json`, when there is one) but not in the package. Clean Up deletes them after the update, and the old files require them.
- Retention (`pg_update_backup_prune_list()`): recorded archives only, by recorded time, three newest plus the one just written plus the newest of each version.

- A retry with the same package within a day reuses its archive only while that package's replace never finished (`pg_update_backup_reusable()`; the record keeps the package's SHA-256 and `replaced`, set by the replace step): a new backup after a part-way replace would save a mix, but a second repair backs up what is installed now (the first archive's rollback would put back the files from before the first one).
- A failed backup stops the update before anything is replaced, with a message naming the setting. `update_backup` (config, 2026.11.0 step 11.0.6, default 1; Settings › Updates and maintenance › Update Channel) turns it off.

## How is it rolled back?
- Repair Software (administrators) lists the archives (`pg_update_backup_list()`); action `software_rollback` → `pg_update_rollback()`: the archive is copied to a private folder and only the copy is hashed and read (a manager could swap it between), in calls (`update-replace-resumable.md`); `software.zip` is copied out with its checksum checked (`pg_restore_archive_copy()`).
- It is written with `pg_extract_archive()` in reverse order (`update-replace-window.md`); then the added files are deleted, the update's order walked back (`pg_update_rollback_delete_order()`, names through `pg_update_safe_entry()`).
- Then the bytecode cache is cleared (`pg_update_clear_opcache()`), status/integrity/schema caches dropped, the update check's stamp reset, `config.version` set back to the archive's version when newer; `pg_update_build_restore()` writes the archive's build file back, or deletes it when the archive names none (`update-beta-builds.md`).
- The database is not touched: newer columns stay, the older code ignores them, the next update reruns those steps. To put the database back too, restore the same archive on the installation screen: it holds `sql.sql` and no `files/`/`layouts/`, so the installer keeps the site's files. That loses everything written since the update; both screens say so.

## Why a record outside the backup folder?
- Managers can upload into `data/backups`, and a rollback replaces executable code. Only an archive this site made is used: its SHA-256 is written to `data/update_backups.json` at creation and compared before anything is extracted. An unrecorded or changed archive is listed but refused (it can still be restored as a database backup).

## Why is the rollback not on the update screen?
- That screen opens only while an update is pending; Repair Software is admin-only.

## How was it tested?
- `tests/update_backup_test.php` (also the resumable state, `update-backup-resumable.md`); sandbox with a fake package: refusals, files restored byte for byte (also after Clean Up), the added one deleted.

Related: docs/memory/platform/update-backup-resumable.md
