---
name: update-backup-resumable
description: The update backup step a unit at a time (#17145, issue #16345): 20 s calls, batch sizes, the state folder data/temp/update_backup_*, the screens' shared step runner and the failure reason they show
module: update
---

## Why is the backup step resumable?
- Live sites stopped at step 3 of 4 of Software Update with "The backup before the update could not be written. Nothing was changed.": one request dumped the whole database and zipped thousands of files, and Cloudflare (524 at 100 s) or LiteSpeed cut it before PHP answered. Repair Software runs the same step.

## How does one call work?
- `pg_update_backup_create($package, $run, $seconds)` (`includes/fn/update.php`) works up to `pg_update_backup_step_seconds()` (20 s), a unit at a time from `pg_update_backup_state_next()`: one table's dump (`sql/<n>.sql`, triggers skipped), then views and triggers (`sql/objects.sql`, every table excluded), then `pg_update_backup_file_batch()` (250) files into `software.zip`, then the pack: note and parts joined into `sql.sql`, `manifest.json`, the archive moved into `data/backups`.
- `$seconds` 0 runs to the end in one call. The archive's name, contents and hash record are what `update-backup-rollback.md` describes; rollback reads it unchanged.

## Where is the state, and how does the screen go on?
- `data/temp/update_backup_<YmdHis>_<8 hex>/state.json`, written after every unit (`pg_update_backup_state_advance()`), so a stopped call loses only its unit.
- The step answers `status` success, `done: false`, `run` (checked by `pg_update_backup_run_id()`) and the progress line ("Backing up the database: 12 of 80 tables..."); the screen calls `step: "backup"` again with `run` until an answer without `done: false`.
- The first call (no `run`) deletes every `update_backup_*` folder first: one is left only by a request the server stopped, and nothing goes on from it. A `run` whose state is missing or names another package: "The backup was stopped and cannot go on. Start the update again."

## What does the screen show when a request fails?
- Both screens run the four steps through `pg_update_steps_script()` (`window.pgUpdateRunSteps`). A request that got no JSON answer shows the step's text, then "The server answered with HTTP 524: <first line>" (an HTML page's `<title>`, else the first non-blank text line, 200 characters at most), "The server answered with HTTP 503." with no body, or "The connection closed before the server answered." (`window.pgUpdateFailureText`).

## What is left?
- A single table that takes longer than a proxy waits still fails. Tables are dumped one by one, not in one snapshot.

## Tests?
- `tests/update_backup_test.php`: unit order, resume after a stopped call, run id, failure text through Node.
- Sandbox: 481 tables and 3442 files at a 1 s budget took 8 calls from Repair Software; the joined `sql.sql` restored into an empty database with every table and row; rollback from the archive wrote all 3442 files.

Related: docs/memory/platform/update-backup-rollback.md, docs/memory/release/upgrade-runner-behavior.md
