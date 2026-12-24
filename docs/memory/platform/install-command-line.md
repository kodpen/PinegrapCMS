---
name: install-command-line
description: php install/index.php install (PR #621): a site from PG_INSTALL_* variables without the screen; PG_INSTALL_DESIGN=later, country, time zone; what it refuses, output and exit status, how the screen's code runs
---

## What does it do?
- `php pinegrap/install/index.php install` installs a starter site (default `english_default`) into an empty database with the installation screen's own code; `includes/install_cli.php` turns the `PG_INSTALL_*` variables (`install_cli_variables()`) into the form's fields. The Docker `install` service runs it (`docker/install.sh`, platform/docker.md).
- Required: `PG_INSTALL_DB_HOST`, `_DB_NAME`, `_DB_USER`, `_ADMIN_EMAIL`, `_ADMIN_PASSWORD`. Database values not set come from a data/config.php that names a database. An empty variable counts as not set.

## How is a site installed in its own country's region? (#20037)
- `PG_INSTALL_DESIGN=later` posts `design_template` = `later`: the screen's new path (`install-baseline-path.md`), the words of `PG_INSTALL_LANGUAGE`, no sample content. The site is closed to visitors until its first design (`install-design-later.md`); the last line says so.
- `PG_INSTALL_COUNTRY` (two letters) and `PG_INSTALL_TIMEZONE`, both optional, are posted as `install_country` and `install_timezone`; without them the language's home country and that country's time zone.
- `later` is the one value. All 57 shipped templates have widgets whose layouts the editor's JavaScript builds (`pg_design_template_starter_kinds()`), so none installs without a browser; a test fails when one does, and its key could then be taken.
- Refused before anything is written, by name: another value of any of the three, and `PG_INSTALL_STARTER` set together with `PG_INSTALL_DESIGN` (the classic sample keeps its own region). An empty variable is not set, as Docker passes it.
- Without `PG_INSTALL_DESIGN` nothing changed: `english_default` as before; a country or time zone given is checked and a `note:` line says the classic sample site does not use it.

## What does it refuse?
- A site in data/config.php's database: `skipped:`, exit 0, whatever the variables say (checked first), with the automated upgrade command when the database is behind the code. It never reinstalls.
- A site in the variables' database: the screen's notice, exit 1.
- Backups: restore stays on the screen, which shows what a backup holds.
- Not quotes or backslashes in a database value (refused until PR #741): the fields go through `pg_config_install_content()`, the screen's writer, which escapes them (core/init-constants-and-config-file.md).
- An administrator e-mail that `filter_var(…, FILTER_VALIDATE_EMAIL)` refuses: exit 2, "PG_INSTALL_ADMIN_EMAIL must be an e-mail address…" (the screen leaves the format to its browser field). 

## Which path does config.path get?
- PATH, next to the host name (`UPDATE config SET hostname = …, path = …` in install/index.php), on the screen and here (`SCRIPT_NAME` from `PG_INSTALL_PATH`). A job run from the command line reads PATH from that column; before PR #1093 it kept the starter dump's `/dev/` until the first web request, so alert e-mails linked to `/dev/pinegrap/…`.

## What does it print, and the exit status?
- Each `add_install_step()` as `[  1.2 s] label: detail` (`warning:`/`error:` marked), in the site's language; then one English line `ok:`, `skipped:` or `error:`, like the automated upgrade's cron answer. Exit 0 installed or skipped, 1 failed, 2 a variable missing or wrong (usage text).
- An installer check that ends with `exit('…')` would exit 0: `install_cli_shutdown()` adds an `error:` line and status 1 from a shutdown function it registers during shutdown, so the runner's own guard reports a fatal first.

## How does the screen's code run without a request?
- `install_cli_begin()`, right after config.php: the fields in `$_POST`/`$_REQUEST`, `$_GET['local']` = the language, `$_SESSION = array()` (no `session_start()`), `HTTP_HOST` = `PG_INSTALL_HOSTNAME` (config.hostname), `SCRIPT_NAME` from `PG_INSTALL_PATH` (PATH), `SERVER_SOFTWARE` from `PG_INSTALL_WEB_SERVER` (which rules file is written).
- In install/index.php: no CSRF check for it; `start_install_stream()` opens no page; `return_to_form()` prints the form's errors and notices; the dump loads step after step in the same process (`pg_restore_step()` loop) instead of ending the request; an upgrade failure gets the automated upgrade's text.

## Where was it checked?
- #20037, MariaDB 10.11: without the new variables the database equals development's but for the password hash, and the printed steps are the same; `later` with JP, DE (by language) and ES; each wrong value left the database and files untouched. `docker/install.sh` was run outside a container.
- Cloud sandbox, MariaDB 10.11: both starters, nginx rules, config-named database, rerun, wrong password, unreachable server, a site in the variables' database, a failing upgrade step, sign-in as the new administrator, job.php after it; the screen's install (`tools/check_install.sh`) unchanged. Docker: `tools/check_docker.sh` in CI.
