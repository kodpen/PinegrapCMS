---
name: install-upgrade-run-states
description: What the upgrade screen says while it runs and after - heading, moving bar with the seconds, second tab, reload, failure (#23462)
module: install_first_day
---

## What did it look like before?
- One version is applied from 2026.4.10 on, so the bar stood at 0 % until the end (11 to 36 s) and nothing moved; the heading said "A new version is ready" and the notice asked for a backup during the run and after its end (#23462).

## What does the heading say?
- Opened: `pg_install_upgrade_state()` (`includes/install/states.php`): `ready` "A new version is ready", `running` "The upgrade is running" while another request holds the lock, `unfinished` "The upgrade is not finished" after a failed version (`upgrade_last.json`) or a killed request (`upgrade_started.json`, `includes/fn/upgrade_log_line.php`).
- The button follows: "Start the upgrade", "Follow the upgrade", "Continue the upgrade". Following is a press, never by itself: once the lock is free the same request applies the versions.
- From the press on `pg_upgrade_say_state()` in `install/index.php` sets it: `running`, then `done` "The upgrade is complete", `undone` (a step was left out) or `stopped` for a failed version, a lost connection, an expired session.
- Reloaded after the end, the page is the installer's first step; the existing site's warning adds "It is at version …, and no upgrade is waiting."

## What moves?
- `#pg_run_bar` carries `progress-bar-striped progress-bar-animated` while it runs. One version fills the whole width without a percentage, as nobody knows how much of it is done; several show their share.
- `#pg_run_percent` counts the seconds since the press, outside the live region `#pg_run_now`, which names the version and is written only when its text changes. With reduced motion the stripes stand still and the seconds still count.

- While one statement runs for minutes a notice above the bar says why: `install-upgrade-standing-still.md`.
- "The last run stopped at" is listed once, though every answer brings it while another run holds the lock.

## What gives way?
- The count, "Before you start" with the backup button, and the backup notice go with the press; the notice goes already when the backup made on this screen is ready.

## How is a slow step tried?
- `LOCK TABLES orders WRITE; SELECT SLEEP(20)` in another MySQL session holds the step; the built-in PHP server needs `PHP_CLI_SERVER_WORKERS` for a second tab. Taking ALTER from the database user makes a step fail.

Related: docs/memory/platform/install-other-states.md, docs/memory/platform/install-upgrade-standing-still.md, docs/memory/release/upgrade-runner-behavior.md
