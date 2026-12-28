---
name: shared-hosting-hunt
description: Bug hunt of a whole site on ordinary shared hosting (128 MB, 30 s, disabled functions, open_basedir, 8 MB uploads, mail() alone): what was fixed, what read clean, what was left
---

## What host was it walked on?
- Two sandboxes, PHP 7.4.33 and 8.1.34 under FPM: `memory_limit` 128M and `max_execution_time` 30 fixed by the host, `request_terminate_timeout` 30 s, no OPcache, `exec`, `shell_exec`, `proc_open` and `set_time_limit` disabled, `open_basedir` on the account and `/tmp`, uploads 8 MB, short `wait_timeout`, 4 MB packet, `mail()` alone, cron hourly or none.
- A setting the host fixes (`php_admin_value`) is what makes the difference: `pg_ini_set()` is then refused. A sandbox where the raise works hides the memory and time faults below.

## What was fixed (#22989)?
- A save that announces an event (seen on photo uploads) answered a bare 503 after storing its record: `api/api-webhook-events.md`.
- On PHP before 8.1 no automatic backup was ever kept: `auto-backup-resume.md`.
- Workspace, Messages, e-mail and API settings screens answered a bare 503: now the sentence to give the host, `request-memory-limit.md`.
- A product import of 12,000 rows ended in a bare 503 with Continue only on the next visit: `core/list-import-goes-on.md`.
- The answer of Check for Updates was scrolled out of view, and did not say what to ask the host for: `update-check-errors.md`.
- Two open_basedir warnings in the error log at every cron run and update check: `pg_ca_bundle_php_store_present()` asks silently.

## What read clean?
- The install (8.5 s, memory advice shown); 387 panel screens but the Workspace's; first saves under 0.6 s; a photo too large answers 413 with a sentence.
- A product import of 3,000 rows (10 s); Continue finishes the cut one with no row twice.
- An order by offline payment (0.55 s), its mails without a cron sent in the request; with `mail()` failing the order stands and the Site Log says to set up SMTP.
- `job.php` on the command line; a cron never set up is told on the launch journey and under Scheduled jobs.
- A campaign to 100 contacts: 25 a run, none twice.

## What was left?
- With an hourly cron an order's mails wait up to an hour when a job ran within the 15 minutes before: issue #23020.
- 25 campaign mails a run ("Max. a run") take four hours for 100 on an hourly cron; no screen says so.
- With 128 MB fixed and no OPcache the Workspace cannot open on PHP 8: the host has to change one of them. A warm PHP 7.4 worker opens most of its screens, since memory it kept is not counted.
- A site with a listening webhook subscription still loads the Workspace on such a save.
- Not tried: the Send Campaign window, a restore.

Related: docs/memory/platform/disable-functions-rule.md, docs/memory/platform/install-memory-limit.md
