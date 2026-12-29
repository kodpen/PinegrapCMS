---
name: audit-log-screens-hunt
description: Bug hunt of the Audit trail screen (view_audit_log.php), its list, changes fold, CSV and view exports and GET /audit-log, 2026-12-17: faults fixed, what read clean, what was left
module: audit_list
---

## What was fixed?
- "Export this view to Excel" on the Audit trail list wrote only a Site Log line: a copy of the whole trail left no line in the trail, unlike Export CSV. `pg_audit_list_source()` now gives the source an `exported` callable, run by `pg_panel_list_table_export()` once the file is whole: action `export`, type `audit`, after side from `pg_audit_list_export_after()` (`format` `xlsx`, `rows`, the filters, `search` cut to 250).
- The same file's Changes column read "2 fields" (the fold's text): the cell now exports the changed field names, comma-separated (`pg_list_cell_export()` in `pg_audit_list_row()`).
- The fold itself says "1 field" for one changed field; it read "1 fields" in every language with a plural.
- Tests: `tests/audit_list_test.php` (`test_audit_list_row_changes_export_names_the_fields`, `test_audit_list_export_after`).

## What read clean?
- Gates: the screen, `list_table_rows`, `audit_log_changes` and the view export all stop above Manager (role 2); the Open icon follows the target screen's gate (`pg_audit_view_can_open()`); every linked screen admits Manager.
- Filters: dates as whole days in the site's time zone (`init.php` sets it), an unreadable date kept with "Enter a valid date.", every value bound, LIKE wildcards literal; keyset paging with an id tie level; all columns NOT NULL.
- Values: every stored value and name escaped with `h()`; the fold's HTML is built on the server. Secrets masked at write by name; every secret-looking `config`/`user`/`api_apps` column from the migrations matches `pg_audit_secret_key()`.
- CSV: formula guard on every cell, BOM, no-store; the Excel copy of the CSV types ID, Date, User ID, Record ID.
- Names: every action and type the writers store has a `lang()` name in `pg_audit_view_labels()`.
- `GET /audit-log`: filters checked by the schema (enum source, int entity_id), a dropped action/type/request is 422, `to` as a bare day counts the day whole.

## What was left?
- A settings line's name links to the history of all settings lines (entity_id 0), not of its category: a label filter would also match other keys; not changed.
- The designer's activity tab (`includes/fn/designer_activity.php`) also reads `audit_log`; it is the designer area's and was not hunted here.

Related: docs/memory/core/audit-trail-screen.md, docs/memory/ui/audit-log-paging.md, docs/memory/ui/list-view-export-action.md
