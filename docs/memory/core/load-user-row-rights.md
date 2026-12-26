---
name: load-user-row-rights
description: Which rights pg_load_user_row() carries and in what form; a basic user's calendar and email campaign rights were missing for assistants, tags and notices
---

## Which rights does the row carry?
- `pg_load_user_row()`, and for several people at once `pg_load_user_rows()`, which holds the SQL (`includes/authentication.php`): `role`, `manage_ecommerce`, `manage_ecommerce_reports`, `manage_forms`, `manage_contacts`, `manage_calendars`, `manage_emails`, the ERP, packing and Workspace rights. Not create pages, visitors or the page type rights: for those read the raw row (`workspace/assistant-screen-rights.md`).
- The `user_manage_*` ones are the stored `'yes'`/`'no'`, not booleans (`role-gates-hunt.md`).

## What was missing?
- `manage_calendars` and `manage_emails`. `ws_viewer()` reads both, so for an account loaded by id (`ws_ai_viewer()`, an application's owner, a notice's reader) a basic user holding them counted as not holding them: Pinegrap AI refused their calendars and campaigns, and a calendar event's tag stayed closed, though the panel opened them. Roles 0 to 2 were not affected.

## What keeps it so?
- `tests/user_row_rights_test.php`: every `$user['…']` right `ws_viewer()` reads is a column of the row. A right added to `ws_viewer()` goes into `pg_load_user_rows()` too, under a column probe when an upgrade adds the column.

Related: role-gates-hunt.md, permission-columns.md, get-file-shared-code.md
