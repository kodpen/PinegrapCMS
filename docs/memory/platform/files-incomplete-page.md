---
name: files-incomplete-page
description: A module of the software that is missing or cut answers 503 with a plain page (includes/files_incomplete.php) instead of an empty 500; what it covers, what it costs, what it cannot see
module: errors
---

## What does a request answer when a file of the software is missing or cut?
- 503 and `Retry-After: 30` with a short page in Turkish and English: come back later, and for the administrator that the files are incomplete and are to be copied again from the update package. No path, version or file name. Before, every address was an empty 500 (#23645).
- In a folder where nothing was installed yet (no `DB_HOST`, `data/config.php` without code) the page speaks of the upload that stopped and of the installation package (`pg_files_incomplete_new()`).
- `api.php` and other calls that want JSON get `code: files_incomplete`; the Site API and MCP get it in their error envelope; a cron run gets the log line.
- The server's log names the file, in a line of its own beside PHP's.

## Where is it?
- `functions.php` registers one shutdown function before its first module; it loads `includes/files_incomplete.php` only after a fatal error. No `file_exists()`, nothing looked up on a request that works.
- The file uses no database, no `lang()` and no other module; it asks before it calls one.
- While `functions.php` loads, `display_errors` is off: on a host that shows errors PHP printed the path and sent the headers before the page.
- A missing or cut file that is loaded later is an exception, which `pg_error_uncaught()` hands to the same page.

## Which errors are answered so?
- "Failed opening required" of a file of the software, and a parse error in one (`pg_files_incomplete_file()`). Not a file in `data/`, not code run with `eval()`: those are the site's own.
- While files are being replaced, `api.php` keeps its `updating` answer (`api/api-php-during-update.md`). A failure of the Site API after it has loaded keeps `includes/api/fault.php`'s.

## What can it not see?
- A file cut between two functions, or emptied: it loads, and the request ends later in "Call to undefined function", which a fault of the code looks like too.
- `init.php`, `functions.php` and what `init.php` loads before it (`data/config.php`, `includes/db_guard.php`): the page is not there yet. The installer's address answers with it also then: `install/index.php` asks for it at its top.

Tests: `tests/files_incomplete_test.php`.

Related: docs/memory/api/api-php-during-update.md, docs/memory/platform/update-replace-window.md, docs/memory/release/update-cut-old-updater.md
