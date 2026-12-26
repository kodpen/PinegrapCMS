---
name: panel-smoke-check
description: Panel smoke at the end of tools/check_install.sh (#12342): signs in, opens every main menu screen once, fails only on a fatal error; mysql:8.4 only; run by hand
---

## What does the panel smoke do?
- After the install and the reinstallation, `tools/check_install.sh` signs in as the administrator it installed with (`admin` / `Check-Install-2026`), opens the dashboard (`welcome.php`) and requests every address of the main menu's own links once with GET: about 150 screens, some 15 seconds.
- `tools/panel_smoke.php` holds the pure parts, tested in `tests/panel_smoke_test.php`: `urls` reads the links of `nav#menu` (rows and panel entries, nested `nav` included) in the saved dashboard; `check` judges one answer.
- Why (owner 2026-11-29): #12325 landed with every check green and each panel page that draws the main menu stopped with "Call to undefined function pg_seo_schema_ready()" (#12342, fixed by #12345). `tools/test.php` runs all test files in one process, so a file an earlier test loaded hid the missing `require_once`; the install check opened no panel page.

## Which links are opened?
- Only a screen directly in the panel folder (`/pinegrap/<name>.php`), with its query, without its fragment, each address once.
- Left out: a link outside the panel (another host, the public site, `/pinegrap/install`), one with a `target` other than `_self`/`_parent`/`_top`, one with `data-confirm-content`, one with a `token` in its query, and a file name with `logout`, `sign_out`, `delete`, `remove`, `export`, `erase`, `purge` or `download` as a word.
- Only the sign-in form is posted. A role other than the administrator, a form's save, the visual designer and a fault that needs stored data are not covered; the site's own pages are `site-smoke-check.md`.

## What counts as a failure?
- No answer or a status of 500 and above; a body holding "Fatal error" or "Uncaught"; a new "PHP Fatal" line in the built-in server's log; a new entry with `"level":"fatal"` in the panel's own error log (`data/temp/php_errors.log`, `includes/fn/errors.php`). A warning, a notice, 404, 403, a redirect and a module that is off pass.
- The panel's exception handler answers a fatal error with 500 and "An unexpected error occurred." and writes the cause only to its own error log, so the smoke reads that log after the byte offset it had before each request. The failure prints the address and that line ("error log: Error: Call to undefined function … in …:70").
- A failure on the dashboard stops at once (the menu cannot be read); on a menu screen the rest still run and the count is printed.

## Where does it run?
- In `install-check.yml`, only on `mysql:8.4` with PHP 8.6 (`PANEL_SMOKE: 1`); the other five servers would repeat the same PHP. It runs when the matrix runs (`install-check-filter.md`): every merge train and push, a pull request only when it touches the install paths or `tools/`.
- Shown in #12356: red on the tree before #12345 ("/pinegrap/welcome.php: error log: Error: Call to undefined function pg_seo_schema_ready() …"), green on development.

## How is it run by hand?
- A local MySQL or MariaDB with an empty database and its user (on the cloud sandbox: `apt-get install mariadb-server`, `service mariadb start`), then `git checkout pinegrap/data/config.php` and `PANEL_SMOKE=1 DB_HOST=127.0.0.1 DB_USERNAME=pinegrap DB_PASSWORD=pinegrap DB_DATABASE=pinegrap bash tools/check_install.sh english_default 8000`. Restore `pinegrap/data/config.php` afterwards; it is never committed.
- Reset config.php before a second run (`git checkout pinegrap/data/config.php`), or the installation screen sees a site and answers its lock screen. The script's server runs with `opcache.revalidate_freq=0`: by default a reinstallation right after a walk met the old config.php: "the database is at '2026.11.0', expected 2026.11.0".

Related: docs/memory/workflow/site-smoke-check.md, docs/memory/workflow/ci-workflows.md, docs/memory/workflow/install-check-filter.md, docs/memory/ui/main-menu-products-out-of-stock.md
