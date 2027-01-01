---
name: install-load-failure
description: The installer when loading the starter site or a backup fails (no CREATE right, full disk): the form returns with the server's reason and statement; the site log line never ends the request
module: install_log
---

## What does the installer show when the load fails?
- "The installation was stopped." with the server's own reason and the first 160 characters of the statement, and "Try again" (`$install_restore_failed` in `install/index.php`, `return_to_form()`).
- A user known to lack CREATE, DROP or ALTER is refused before that, at the Database step and at Install (`pg_install_grants_refusal()`).
- The site log gets a line only when the database has a `log` table, through `pg_install_log_activity()` (`includes/fn/install_log.php`). A line that cannot be written is left out: `log_activity()` alone ends the request on a failed INSERT, with that INSERT's error in place of the reason.

## Which requests of the installer can meet a database without a site?
- A failed load, a backup of a newer version, a discarded unfinished restore, an expired session while `config.php` names an empty database. All log through `pg_install_log_activity()`; the others run only on a site.

## What does a full disk look like?
- The server's words ("No space left on device") with the statement. A MyISAM table on MariaDB is different: the server waits for free space instead of failing the statement, so the screen waits with it. (confirmed 1, 2026-12-25: MySQL 8.0, MariaDB 10.11)

## Why?
- Symptom (issue #20952): a new installation by a user without CREATE ended with "Query failed. Table '….log' doesn't exist"; the missing right was shown nowhere. The same on a full disk, where a site's own `log` table cannot take the line either.

## What pins it?
- `tests/install_log_test.php`.

Related: docs/memory/platform/install-run-screen.md, docs/memory/platform/install-new-path-hunt.md
