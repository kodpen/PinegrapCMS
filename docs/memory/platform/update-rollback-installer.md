---
name: update-rollback-installer
description: Rolling back to a pre-update archive from the installer when the upgrade after an update failed and every panel screen goes to install/index.php (#12631)
module: update
---

## Why can Repair Software not roll back after a failed upgrade?
- The update replaced the files, the upgrade on the installer stopped, so `config.version` stays behind the code. `pg_require_current_schema()` then sends every panel screen, Repair Software included, to the installer, and the `software_rollback` call of `api.php` answers 503 (#12631).
- The gate stays: a screen behind it may assume the current schema (`release/upgrade-bridge-rule.md`). Letting Repair Software through would run it on the older schema, so the rollback is offered on the installer instead.

## What does the installer offer?
- The upgrade screen ("A new version is ready") shows a **Roll back the update** card under Software upgrade, not on a hosted site (`pg_hosted()`).
- It lists `pg_update_rollback_offers(pg_update_backup_list(), config.version, pg_code_version())` (`includes/fn/update.php`): recorded archives whose version is not newer than the database's, newest first, the first one chosen. No card when there is none.
- One newer archive is offered too: the one taken before a reinstall of the running version (Repair Software, another beta build, the stable release over a beta). That reinstall sets `config.version` one entry back to rerun the version's steps (`update-beta-builds.md`); when the rerun stops, the archive's version is the code's and the database is at `pg_upgrade_previous_version()` of it (`pg_update_rollback_same_version()`).
- The same for a later version over a recorded beta build (#22707): the archive's record names its `build`. Nothing else newer than the database is offered.
- Architect (2026-12-15): offer that archive and write its version back after the rollback; before, the card offered nothing after a failed reinstall.

## What does the button do?
- It posts `install_action=update_rollback` with `update_rollback_name`; `output_install_update_rollback()` answers it only after the lock (administrator signed in or screen unlocked).
- Checks: the form token, `install_bridge_open()`, not hosted, the name among the offers; else "That backup cannot be used." back on the installer.
- Then `pg_update_rollback()` (`update-backup-rollback.md`) in calls: the first answers with a page (`pg_install_ui_rollback_run()`) whose script posts again with `update_rollback_call` for a JSON answer; without the script its Go on button posts the next part. At the end one activity log line as on Repair Software and the way to the panel.
- The schema is not changed. When the stopped upgrade had already applied versions past the archive's (2026.4.9 files, the database at 2026.4.10), `config.version` is set back to the archive's version, so the old files and the number match and the panel opens without the upgrade.
- After either of those archives, `config.version` is written back to the archive's version: the database had run that version's steps before.
- Until #15470 the reset compared the `VERSION` constant, which the installer defines as `true`, so it never ran there: the panel opened under the later number, and the file integrity check and the next backup's name read the wrong version. `pg_update_rollback_version_reset()` now compares the value read from `config`.

## How was it checked?
- `tests/update_backup_test.php` (`test_update_rollback_offers`).
- Sandbox: `config.version` set to 2026.4.10 with a recorded archive; `/pinegrap/` went to the installer, the card showed at 1440 and 390 px, the button wrote the archive's file, logged the line and redirected to the panel.
