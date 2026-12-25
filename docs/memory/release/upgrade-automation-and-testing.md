---
name: upgrade-automation-and-testing
description: Cron/automated upgrade entry points (AUTOMATED_UPGRADE_SECRET), admin-session behavior, and where the upgrade system test protocol lives.
---

## How is an upgrade run from cron?
- `php pinegrap/install/index.php automated_upgrade` (needs no key), or `install/index.php?automated_upgrade=true&secret=<AUTOMATED_UPGRADE_SECRET>`.
- The constant lives in `data/config.php`, is opt-in, at least 16 characters; if absent the URL path is closed. Both run in one request and answer plain text.
- A wrong key gives 403 plus an attempt counter.
- The installation has a command line mode beside it (`php pinegrap/install/index.php install`): docs/memory/platform/install-command-line.md

## What does an admin session get?
- An administrator session (redirect from `software_update.php`) needs no key and lands on the screen: the loop starts by itself; if no version is pending it returns to `welcome.php`.

## What does an install in a subfolder answer to `?automated_upgrade=true`?
- A GET with no `secret` parameter and no session cookie of the install's own, while the database is behind the code, is sent to the plain `install/index.php` by a relative address, where an administrator signs in. It is not counted as a failed attempt (`pg_session_install_upgrade_plain()`).
- An empty or wrong secret, any other method, a level database and an install at the root get the 403 as before.
- Why it stays for good: the updater of a release from before the session per install (docs/memory/platform/session-per-install.md) sends the administrator to that address, whichever later version the site lands on.

## How is the upgrade system tested?
- Every schema step: run it twice on a dev DB; the second run finds every statement already in place (`how-to-add-migration.md`).
- A fake-MySQL harness (old/new equivalence, double run, mid-run interruption) is in the development records: the old code failed in 26 of 41 versions on a double run, at 84 interruption points; the new code failed in none.
- On real MySQL and MariaDB servers: `tools/check_install.sh` and the CI workflow install-check.yml, see docs/memory/release/database-server-compatibility.md
- Every new version also needs the bridge test (previous released DB + new files): see docs/memory/release/upgrade-bridge-rule.md
