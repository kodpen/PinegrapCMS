---
name: volunteer-file-loads
description: A volunteer file loads the functions it calls: which volunteer files functions.php loads, which are loaded where needed, where a function several of them call stands
module: volunteer_programmes
---

## What is the rule?
- A volunteer file loads the functions it calls.

## Which file holds what?
- In `functions.php`, so always there: `includes/fn/volunteer_shifts.php` (the pure rules), `volunteer_programmes.php` (the store's reads), `volunteer_events.php` (the announcements).
- Every other `includes/fn/volunteer_*.php` is loaded by its callers and names what it needs in a `require_once`, at its top or in the function that calls.
- A small function several of them call stands in one of the three, not in a file that itself loads the callers: `_pg_volunteer_row_name()` (a volunteer's name on a list row) is in `volunteer_programmes.php`.
- `volunteer_programme_setup.php` needs `includes/settings/fold.php`, which ends the request without `PG_SETTINGS_ENTRY`: it defines the constant before the `require_once`.

## What keeps it?
- `tests/volunteer_file_loads_test.php` reads each volunteer file and each caller of one, and names a call whose file is not loaded there.

Related: docs/memory/core/volunteer-overview.md, docs/memory/core/functions-php-split-rules.md, docs/memory/platform/request-memory-ceilings.md
