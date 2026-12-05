---
name: bug-hunt-areas-install-run-continues
description: Bug hunt of a new installation continued across requests (IR1-IR3, #12603, #12632, #12672), 2026-12-04: the cut request, the owed last steps, a restore; what was fixed and what read clean
---

## What was the area?
- Given on 2026-12-04: a new installation whose versions and last steps run over several requests (`install/index.php`, `includes/migrations/runner.php`, `includes/fn/install_owed.php`, `includes/fn/backup_restore.php`).
- The installer's continued run opened again later was hunted on 2026-12-01 (`bug-hunt-areas-installer-continued-run.md`).

## What did it fix? (#13137, tests/install_run_continues_cut_test.php)
- The owed last steps ran again, the design template too, when a door holding an older copy of the state took the lock after another door had finished and forgotten it; the state was written back.
- A continuation that met the request before it still at work (sessions without a lock) showed "The installation was stopped" with the backup lock's text; it now waits and posts again, and never starts a new installation over one that ended meanwhile.
- A continuation the installer's lock turned away (session gone, window over) loaded the lock screen in the hidden frame, and Continue looped on "stopped": now Sign in.
- A cut request the server finished showed only a bare "complete" line, with no button: now the result with Control Panel.
- All in `platform/install-run-cut-request.md`.

## How was it checked?
- Dev MariaDB 10.11 with `php -S` and four workers: the installation posted with curl and cut at 2, 6 and 15 s, then posted again as the screen does; the server killed at 6 s and continued with the same session (it went on at the next version) and with a new one (Sign in). Each time one administrator and one shipping e-mail.

## What read clean?
- The runner's deadline and pause (a version is written before the next starts), the progress file's id, the owed steps' order and day limit, the panel's once-a-session sending, the upgrade screen's step answer running the owed steps.

## What was left?
- The no-script fallback of a continue says "The backup is loaded in steps" for a starter site's versions too; without script the installation needs a sign-in after the first request.
- A request cut after the administrator was created and before the state's phase `upgrade` would, on its continuation, find that administrator and say "The backup already has the user"; the window is about a second.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/platform/install-owed-steps.md
