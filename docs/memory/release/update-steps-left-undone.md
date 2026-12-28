---
name: update-steps-left-undone
description: A migration step that lacks something calls install_undone() - the result says the update is not finished, names what is missing, and the step runs again with the next update
module: install_owed, backup_restore
---

## What does a step do when it lacks something it needs?
- It calls `install_undone(__FUNCTION__, lang('<what was not done>, <what is missing>'))` (`includes/migrations/runner.php`) and returns. Never `install_skipped()`: that says there was nothing to do.
- A step that needs the site's key or a table asks first whether there is work at all; no work is `install_skipped()`.
- The version is still written: what is missing may only come once the site runs. A failing statement stays what it was, a failed version.

## Where is the step kept, and when does it run again?
- `config_text` row `upgrade_undone`: JSON, step name => version and text. Written by `install_undone_settle()` just before the version number, emptied once the step no longer says it.
- The next update runs it, whatever its version (`install_undone_run()`), and so does Repair Software, "Run the database upgrade steps again". Only names shaped like a step (`upgrade_<version>_…`) are called; a step the files no longer have is let go.

## What does the administrator see?
- "The update is not finished", with the lines of the steps and the way to run the update again, in place of the complete text: the upgrade screen, the installer's end after a restore, an end shown behind a cut answer, the page of Repair Software's session route.
- The command line prints `not finished, run the update again: …` and exits 0.
- The block is `pg_install_ui_undone()` (`includes/install/run.php`), id `pg_install_undone`; the scripts tell the end by that id.

## Does an update that follows a restore do all that an update in place does?
- Yes. What the installer writes to `data/config.php` in a request is defined in that request too, before the steps run. A new constant that a step reads is added to both places.
- Compared on MySQL 8.0 with a 2026.4.10 backup, restored and updated against updated in place, 495 tables: only the host name, times, logs, the login and values made anew per site differ (2026-12-26). It needs a database server, so it is a trial, not a test.
- Limit: a constant written by hand in the old site's `config.php` (`ECOMMERCE_ORDER_RETURNS_ALLOWED` in `returns_choices`) is not in a backup, so the step sees its default.

## Why did a step take a new table for missing?
- `pg_schema_has()` and `pg_config_text()` remember their answers for the request. The schema helpers (`install_create_table()`, `install_add_column()` and the others) call `install_schema_changed($table)`, which forgets them (#21398). A step that changes a table by its own `db()` calls it itself.

## Which backups are said to have lost emoji?
- The restore question adds a line for a backup of 2026.4.10 or older (`pg_restore_may_lack_emoji()`): its dump was written over a three-byte connection, so it may have lost emoji. They cannot be brought back from it.

## Tests?
- `tests/upgrade_runner_test.php`, `tests/installer_run_test.php`, `tests/install_run_continues_cut_test.php`.
