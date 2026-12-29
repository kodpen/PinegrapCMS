---
name: auto-backup-resume
description: The nightly backup goes on where it stopped: slices shared with the update's backup, what counts as whole, when parts are cleared, the late-backup check and alert
module: backup_auto
---

## How does the automatic backup finish on a host whose time limit never suffices?
- `includes/fn/backup_auto.php` works a unit at a time and saves `data/temp/auto_backup_<YmdHis>_<8 hex>/state.json` after each; the next run goes on from there. Before, every run began again, never finished and left its parts; nobody was told.
- Units, order and dump are the update backup's (`pg_update_backup_state_next()`, `_state_advance()`, `_dump_unit()`): a table each, views and triggers, files (250 or 32 MB), the closing step.
- The archive is written by `pg_backup_append_*()`, not ZipArchive: ZipArchive copies the whole archive each time it is opened to add files, and an entry had to fit into one run. The writer only appends and can stop inside an entry (sql.sql too). ZipArchive opens the closed archive before it is moved into `data/backups`; its size is asked after `clearstatcache()`: PHP before 8.1 answered the size from before the closing step and every backup was thrown away (#22989).
- Without ZipArchive the backup is a folder, copied in the same units into `data/backups/.<name>.new`.

## How large may the archive be?
- Zip64 for an entry or an archive past 4 GB and past 65,535 entries; read back whole by PHP 7.1 and 8.3 and by the installer's reader. 32-bit PHP counts to 2 GB: past it the backup fails with that reason (`pg_backup_append_fits()`).

## How long does one run work?
- `pg_backup_run_limit()`: `JOB_TIME_LIMIT`, or PHP's limit where it cannot be lifted, less a margin; else to the end. A run the server killed leaves the time it worked (`cut`), and later runs end before that.
- Unfinished, the job asks to be due again in 60 s (`pg_cron_due_again()`), asked before the work starts so a killed run counts too. With a crontab line of its own it goes on at that line's next time.
- Five runs stopped at the same place: the backup is given up, its parts go, `backup_failed` names the table.

## Can two runs write the same backup?
- No: `flock()` on `data/temp/auto_backup.lock` for the whole run (`pg_backup_parts_lock()`); it goes with the process. The `cron_runs` lock is 1200 s, extended after units and to 4 h before the remote copy (`pg_cron_lock_extend()`).

## What if the site changes between two runs?
- Tables are dumped one by one, each consistent in itself, not in one snapshot, as in the update's backup: rows written to two tables between runs can disagree (an order without its later line).
- A table dropped meanwhile is left out, a new one is dumped with the views. A file changed while its entry was half-way starts that entry again. After an upgrade or on another database the parts are not used: the backup begins again.

## When are the parts cleared?
- When a newer whole automatic backup exists, when they are finished or fail, or after 7 days without a run going on (`PG_BACKUP_PARTS_AGE`; also with the job off: `pg_backup_parts_sweep()` from the alerts pass). Tools › Clean up does not list them before that.

## What sees an unfinished backup?
- Nothing that lists, counts, restores, downloads, prunes or sends backups: it is not under a listed name. `pg_backup_unfinished()` gives System Status and the alert its start and number of runs; it changes no colour and no score.
- Retention, `last_software_auto_backup`, the Site Log line ("finished in 3 runs") and the remote copy come only once it is whole. A copy the server cuts is sent again at the next run, three times, then recorded as failed.

## What is left?
- One table that alone takes longer than a run never finishes; the five-run rule names it.

Tests: `tests/backup_auto_test.php`. Related: docs/memory/platform/auto-backup-run-claim.md, docs/memory/platform/backup-age-rule.md, docs/memory/platform/update-backup-resumable.md
