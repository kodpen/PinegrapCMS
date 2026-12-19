---
name: upgrade-runner-behavior
description: How the upgrade runner reacts to failing statements, locks and fatals, and how the install screen runs one version per request, with heavy-table preflight.
---

## What happens when a schema statement fails while the runner runs?
- `db()` / `db_value()` / `db_item()`... ask `install_query_failed()` on a failed schema statement: 1050 (table exists), 1060 (column exists), 1061 (index exists), 1091 (DROP target missing), and 1146 on `DROP TABLE` are noted and skipped.
- Every other error (1062 duplicate entry, 1054, 1064...) becomes `InstallQueryException`: the loop marks the version "failed", `config.version` stays at the last completed version, the screen shows the statement + MySQL text. No `exit()`.

## How does the run loop behave?
- `install_run_upgrades($versions, $from_key, array('stream' => true))`: `GET_LOCK` (else `flock`), `ignore_user_abort(true)`, shutdown guard (a fatal error is also written to the progress file).
- The version marker is written the moment the function returns, before anything is printed to the screen: a failed write is that version's failure.
- Under the lock it re-reads `config.version` and starts there when later (`install_locked_from_key()`); a PHP message is reported without server paths (`install_error_text()`); #16849, `upgrade-runner-hunt.md`.
- An interrupted upgrade resumes where it stopped via "Tekrar dene". A syntax error in a file is caught as `ParseError` and stops only that version.
- A step may end its pass with `install_pause()`; the version is then run again instead of being written (`migration-long-steps.md`).

## How does the screen run (since 2026-08-29)?
- One version per request: JS calls `install_action=upgrade_step` with `array('one' => true)` and continues using `next` in the response. `locked` -> wait 5 s; error -> "Tekrar dene"; no response -> "Devam Et".
- A failed step is written to `data/temp/upgrade_last.json`; the "Son koşum" line and the "Yükseltmeye devam et" button on screen open come from it; deleted when the version passes.
- The endpoint does `session_write_close()` after the auth check (a long step must not lock the panel).
- Without JS, form submit falls back to the old single-request flow.
- A new installation (starter or backup) runs its versions with the `deadline` option (#12603; the command line passes none): no version starts once the request has used `install_pause_budget()` (or the dump's shorter step time), a pausing version ends the request, and the screen posts the form again.
- Its restore state is then in phase `upgrade` with the administrator's id. That post alone passes the installer's lock (`pg_restore_upgrade_continues()`: the id posted and in the session, state under an hour old) and jumps to the versions; the last steps run in the request that writes the last version.
- A request the server cuts is posted again by the screen with the id from the progress file; the session holds that id from before the stream starts. The last steps are owed in the state and run once by whichever door finishes the versions, the upgrade screen included (#12632, `platform/install-owed-steps.md`). A version that fails after an update: the screen offers a roll back (#12636, `platform/update-rollback-installer.md`).
- A new version that rewrites a big table: add `'<version>' => array('<table>')` to the `install_heavy_tables()` map; the preflight card builds its row-count / size warning from it. Preflight warns, never blocks.
## What does the runner write to config when the last version is done?
- `software_update_available = '0'` and `last_software_update_check_timestamp = 0`, so the next update check starts from a clean slate. Both columns are integers: never write `''` into them (MariaDB warning 1366 under the session's non-strict sql_mode, a failed statement under a strict one). Fixed in bug #11122; `tests/upgrade_end_config_reset_test.php` scans `runner.php` for it.

Related: docs/memory/release/upgrade-automation-and-testing.md
