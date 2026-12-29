---
name: install-run-screen
description: The installer's run, result and restore way (ND6): steps ticking in the Summary's place, one success block, a fault with Try again, backups as rows over a drop area
module: install_first_day
---

## Where is it drawn?
- `includes/install/run.php`: `pg_install_ui_run()` (run area), `pg_install_ui_run_row()` (a step), `pg_install_ui_result()` and `pg_install_ui_result_actions()` (success block), `pg_install_ui_fault()`, `pg_install_ui_backup_rows()`, `pg_install_ui_backup_drop()`. Style: the "run, result and restore way" part of the installer block in `assets/css/backend.src.css`.
- The ids the page's script and the stream use stay: `#pg_run_area`, `#pg_run_now`, `#pg_run_bar`, `#pg_run_percent`, `#pg_run_console`, `#pg_run_result`, `#pg_zip_area`, `#backup_zip`.

## What does the run look like?
- Install puts `.pg-install-running` on the Summary panel (`pg_install_run_start()`): its rows, note and foot give way, the heading says "The installation is running", and the run area shows what runs now over a bar, then the steps as rows of the server checks' list (`.pg-install-check-list`), ticking as the stream reports them. The warning "A site is already installed in this database" goes too.
- Both copies of the step row (`pg_install_run_row()` on the page, the stream page's own) and the PHP one draw the same row; a warning or error mark carries its hidden word.
- A site from the baseline shows one line "Words and region" (language · country) after "Wrote the configuration", then the open version's line (`install-baseline-path.md`).
- The upgrade's run moves the same area into `#pg_upgrade_run` of the upgrade state (`install-other-states.md`).

## What is the result?
- One success block on both copies (streamed and plain page): the green Result line "The installation is complete" with seconds, tables, files; the administrator line when the backup had one; `$output_install_buttons` ("Set up your site" filled, "View site" quiet, `first-day-sign-in.md`); the e-mail and config.php notes.
- After an upgrade the steps' notes stand with it, to-dos above the buttons and what changed folded under them (`update-screen-notes.md`).
- The heading becomes "Congratulations, the installation is complete!" or, on a fault, "The installation was stopped.".
- The owed-run result screen (`install-owed-steps.md`, `#pg_install_owed`) is drawn by `includes/fn/install_owed.php`.

## What does a fault show?
- The red notice with what stopped (the failed version, "The installation stopped at version" or the upgrade's), the step's message and statement, then a filled **Try again** (`pg_install_retry()`, which posts the same form; every step can run again). `return_to_form()` adds a quiet "Installation" back to the steps. A second cut at the same point still offers **Continue** (`install-owed-steps.md`).

## How does the restore way look?
- "Restore a backup instead" opens `#pg_restore_way`: "Backups on this server" as radio rows (`.pg-install-backup`, the folder or archive name, then date · size · version, or why it cannot be restored as a disabled row), the first restorable one chosen on opening.
- Under them the upload drop area, always shown when the screen was unlocked, otherwise the FTP note. The drop area names FTP into `data/backups` for a file over the upload limit; Backup Manager says where a backup is put back, with the link for administrators.
- Size: an archive's file size; a folder's sql.sql plus the files directly in `files/` and `layouts/` (what the restore puts back). Version: read from the dump's config CREATE TABLE and INSERT (`pg_install_backup_version()`, first 20,000 lines); an archive shows none.
- The new site is a hidden holder (`#pg_source_new_site`) chosen by "Install a new site instead"; with no backup to choose, opening the way chooses nothing and Continue says so.

## What pins it?
- `tests/installer_run_test.php`, `installer_choice_cards_test.php`, `installer_wizard_a11y_test.php`, `install_first_day_test.php`.

Related: docs/memory/platform/install-screen-frame.md, docs/memory/ui/first-day-sign-in.md
