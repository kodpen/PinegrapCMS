---
name: installer-and-update-hunt
description: Bug hunt of the installer and the upgrade screen in bad states (2026-12-31): tables of another program, missing rights, a lost step file, a cut upload, a refused connection
module: install_first_day, install_grants
---

## What was fixed?
- The step file of a version did not reach the server (one failed file of an FTP upload): the screen said "no database change", then "The upgrade is complete", and `config.version` was written over the old tables. `install_step_missing()` (`includes/migrations/runner.php`) now stops at a version that `install_heavy_tables()` names and that has neither file nor function; the message names the file to upload.
- A cut step file (parse error) says the same. A version without a file that is not in that map still counts as code only.
- A database without a site but with tables of another program that carry Pinegrap's names (`orders`, `products`): the installation deleted them, while the connection test counted them as "left alone". `pg_install_replaced_tables()` finds them; the Summary names them and asks ("Delete these tables and install"), the command line refuses.
- A database user without CREATE, DROP or ALTER passed the Database step, and Install ended in "Please check the server error log". `pg_install_grants_refusal()` names what is missing at the Database step, at Install and on the command line. INDEX is not asked for: an installation ends without it. Rights that cannot be told are let through.
- The database refused the connection while the upgrade ran: the screen said "The server did not answer" and "may still be working on it". It now says the reason of `install-database-fault.md`.
- A first upload that stopped half way: the 503 page spoke of an update and of the update package. In a folder without a site it names the installation package. The installer answers so too without `functions.php` and what it loads before it, where an empty 500 stood.
- `data/` not writable and no `config.php` in it: an empty 500. The installer opens and says that the folder cannot be written to.
- "This step takes long" said "There is room on the disk", which a hosting account's quota makes untrue; the notice now names that limit.

## What was opened and is right?
- Sandbox, PHP 8.6, MariaDB 10.11, the web server as a user of its own, 1,440 px light and 390 px dark, English, Turkish and German: a wrong password, a wrong host, `data/` read-only, `data/` full from the start (refused, the database left empty) and with 300 KB left (installed, three sample pictures, said so), a site in a subfolder.
- The upgrade in two tabs with a step held for half a minute: the second follows and ends on the same result; meanwhile the home page, `api.php` and the Site API answer.
- Read only: `includes/update_fault.php`, `includes/fn/install_problem_report.php`, `includes/install/told.php`.

## What was left?
- `includes/install/baseline.sql` missing: a new site is made from the classic sample site in silence, as `pg_install_from_baseline()` is written.
- A step file cut between two functions loads and stops with "Call to undefined function"; the version is not written.
- Not tried: the panel's own Software Update with a real package, Windows, a real hosting quota, MySQL.

Tests: `tests/upgrade_runner_test.php`, `tests/install_first_day_test.php`, `tests/install_grants_test.php`, `tests/files_incomplete_test.php`, `tests/installer_upgrade_states_test.php`, `tests/installer_upgrade_standing_test.php`.

Related: docs/memory/platform/install-overview.md, docs/memory/platform/install-server-needs.md, docs/memory/platform/install-upgrade-standing-still.md
