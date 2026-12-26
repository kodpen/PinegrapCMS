---
name: upgrade-log-line
description: The Site Log's line of an update made from the upgrade screen: one per update, with the version it started from, also when a proxy cuts its last request (#21039)
module: upgrade_log_line
---

## Who writes "The software was upgraded from version … to …"?
- The upgrade screen's step answer (`output_install_upgrade_step()`), once per update. The first request keeps the start in `data/temp/upgrade_started.json`; when the runner answers done, the request that takes that file away writes the line (`includes/fn/upgrade_log_line.php`).
- Without a writable `data/temp`, the request that applied the last version writes it, with the version it found.
- A note of another target version, or newer than the database (a backup put back), is not used.
- The automated upgrade and the form posted without script write no such line.

## Why?
- A request cut by a proxy goes on in the background while the screen asks again. The second request found the database done and logged "from 2026.11.0 to 2026.11.0"; the cut one logged its own line too.
- Each request applies one version, so the version a request finds is not where the update started.
- Test: `tests/upgrade_log_line_test.php`.

Related: docs/memory/release/upgrade-runner-behavior.md
