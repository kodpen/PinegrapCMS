---
name: upgrade-runner-hunt
description: Bug hunt of the upgrade runner (2026-12-19, #16849): includes/migrations/runner.php, versions.php and the install screen's upgrade endpoint; what was fixed, what read clean, what was left
---

## What was fixed?
- The `UPDATE config SET version` after a step sat outside the loop's `catch`: a write that failed (connection gone after a long step) left `install_run_upgrades()` as an uncaught exception. No failure reported, no `upgrade_last.json`, the JSON answer a PHP fatal with full paths. Now it is inside the step's `try`: reported as that version's failure, which runs again next time. Test: `test_upgrade_runner_version_write_failure_is_reported`.
- Callers read `config.version` before the lock. A request that read it, then got the lock just after another request wrote the next version and let go, ran that version again. Now `install_locked_from_key()` re-reads `config.version` under the lock and moves forward only (unknown, earlier or unreadable value: the caller's key). Tests: `test_upgrade_runner_starts_from_the_version_held_under_the_lock`, `..._keeps_the_given_key_otherwise`.
- A failed step's PHP message (a `TypeError` "called in /home/…", a fatal "Cannot redeclare … previously declared in …") went with the server's full paths to the screen, `data/temp/upgrade_last.json` and the progress file. `install_error_text()` keeps the first line and cuts the software's directory and the site's directory above it; the error log keeps the whole fatal. Tests: `test_upgrade_runner_failure_text_has_no_server_path`, `..._failed_step_message_has_no_server_path`.

## How is the runner's loop tested without a database?
- `tests/upgrade_runner_test.php` runs `runner.php` in a child PHP process with fake `db()` / `db_value()` (a failure goes to `install_query_failed()` as on a site) and fake `upgrade_to_9001_*()` versions; the runner's `data/temp` marker files are put back afterwards.

## What read clean?
- Version order: `versions.php` is in `version_compare()` order and no two of its numbers are loosely equal (`==` in `install_version_key()` / `get_version_key()` compares two-part numbers as floats; no pair collides today). The bridge and gate use `version_compare()`.
- Lock: `GET_LOCK(name, 0)` per database, a refusal returns `locked` without releasing the other run's marker; the `flock()` fallback; `IS_FREE_LOCK` clears a killed run's marker; the screen waits 5 s on `locked`.
- A step that throws or pauses is not written; a pause with `one` or a passed deadline ends the request; 720 passes at most; the shutdown guard reports a fatal and releases the lock.
- "Already there" (1050, 1060, 1061, 1091, 1146 on `DROP TABLE`) only for DDL; everything else is an `InstallQueryException` with the statement's first 160 characters.
- The schema cache is cleared when the last version is written; its file name carries `config.version`, so the versions between need no clear.
- Output: the screen's JS sets every answer text with `textContent`; the no-JS failure page passes message and statement through `h()`; the cron answer is plain text.
- PHP 7.1: nothing newer than `Throwable`, `finally` and `??`.

## What was left?
- The lock's fallback file `data/temp/upgrade.lock`, the marker `upgrade_running.json` and `upgrade_last.json` are not named after the database, so two sites sharing one software directory (custom `CONFIG_FILE_PATH`) share them: one site's "Last run" can show on the other. GET_LOCK itself is per database.
- The safety net waves a whole multi-clause `ALTER` through on 1060/1091, so its other clauses do not run. No 2026 step writes such an `ALTER` unguarded (the one in 2026.4.5 is probed first); new steps keep to the `install_*` helpers.

Related: docs/memory/release/upgrade-runner-behavior.md, docs/memory/release/migration-long-steps.md
