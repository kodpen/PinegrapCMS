---
name: bug-hunt-areas-audit-log-screen
description: Bug hunt of the audit log screen (view_audit_log.php, includes/fn/audit_view.php, 2026-12-05, PR #13778): three faults fixed, what read clean
module: audit_view
---

## What did the hunt read?
- `view_audit_log.php`, `includes/fn/audit_view.php` and the list source and changes table in `includes/fn/audit_list.php`: the filters, the WHERE clause, the CSV and Excel export, how a stored side is shown. Its tests: `tests/audit_view_test.php`, `tests/audit_list_test.php`.

## What was fixed?
- A line with one side cut to its names (`{truncated, fields}`) showed "Too large to keep" in both columns, so a large text cleared to '' lost its after value. `pg_audit_view_changes()` now gives `before_names_only` / `after_names_only`; the table hides only the cut side.
- The Type filter listed two "Application" choices (`api_app`, `application_entry`): `api_app` is now "API application".
- The application review desk's actions (`decision`, `score`, `shortlist`, `assign` and the rest), `pack`, and the types `order_pack` and `ws_channel` were shown as stored words in the list, the filters and the search box. Each has a translated name now; a test lists the stored words.

## What read clean?
- Every filter's check (a bad value is dropped, never bound), dates as whole days with a reversed range turned round, the user filter's id-or-name rule, LIKE wildcards taken literally, the settings name search, the WHERE clause bound as `?`.
- The CSV: the export's own line first, slices of 1000 by id, the 50,000 cap, the BOM, the formula guard, the Excel capture; bad dates keep their box with a warning.
- Value kinds (none, secret, cut, JSON, text), the "Open" link's live and role checks, the changes fold's retry after a failure.

## What was left as it is?
- The "who" link passes the name, and a name filter matches part of a name, so "ali" also lists "alice" (the filter's rule in `core/audit-trail-screen.md`).
- A settings line's name links to every settings line: its id is 0 and no filter holds the category key.
