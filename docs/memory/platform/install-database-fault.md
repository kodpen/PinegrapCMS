---
name: install-database-fault
description: The installer when the database data/config.php names cannot be reached: 503, what happened by the connection's error, never "empty config.php" as the way on, the command line's error line and exit 1
module: install_database_fault
---

## What does the installer say when the connection fails?
- "The database of this site cannot be reached", then what happened, what to do, and last why `data/config.php` stays: it holds the key that opens the site's encrypted data. It is emptied only for a new site, after a copy of it is kept elsewhere.
- Before, one bare sentence, sent as 200, told the person to empty `config.php`. Somebody whose database server was down for a moment lost the site's encryption key by following it.
- `output_install_database_fault()` in `install/index.php`; words and rules in `includes/fn/install_database_fault.php`; drawn by `pg_install_ui_database_fault()` (`includes/install/states.php`) as the other states are.
- A database that answers and holds no site goes on to the installation.

## What can it tell apart?
- By `mysqli_connect_errno()`: no answer (2002, 2003, 2005, 2006, 2013, 1053), no connection free (1040, 1203, 1226), user name or password refused (1045, 1698), database not there (1049), anything else.
- A database user without rights beyond their own databases gets 1044 for one that is not there, not 1049 (MariaDB 10.11, tried), so 1044 says "not there, or its user may not open it".
- "Try again in a few minutes" is said only where waiting can help. The page is public: no host, user, database name or server message on it.

## Which answer does each request get?
- 503 with `Retry-After` and `no-store` on the web: the page; JSON for the screen's own calls; a result with Try again for the installation's form in the hidden frame; one text line for the upgrade's address with its key.
- The command line: one `error:` line in English and exit 1, for `install` and `automated_upgrade`. Before, `automated_upgrade` ended with 0, so a cron's monitor read it as done.

## In which language?
- `?local=` first (Try again keeps it), then the language `config.php` names, then the browser's: the site's own language stands in the database.

Tests: `tests/install_database_fault_test.php`.

Related: docs/memory/platform/install-other-states.md, docs/memory/platform/install-command-line.md, docs/memory/platform/site-key-at-the-update.md
