---
name: role-gates-hunt
description: Bug hunt of the panel's role gates and permission columns (2026-12-17, #15950): the product form upload viewer's commerce right; what read clean in the gates, helpers and root endpoints
---

## What was the area?
- How panel screens and their save and action endpoints check who may use them: `validate_area_access()` and the module helpers, the `api.php` general gate and the exempt handlers, folder access, the JSON gates of root URL-called files, and rights read from rows other than `validate_user()`'s. `rights-new-screens-hunt.md` had read the 2026.11.0 screens' rights; this one read the gates themselves.

## What did it fix? (#15950)
- `get_file.php`'s product form upload check took the commerce right from the `pg_load_user_row()` row with a truthiness test. That row keeps the `ENUM('no','yes')` value as it is stored, unlike `validate_user()`, which turns it into a boolean. `pg_pfu_viewer()` now builds the viewer and counts only `'yes'` or `true`.

## Which trap does this name?
- A `pg_load_user_row()` row, a `SELECT * FROM user` row and an API owner row hold `user_manage_ecommerce`, `_forms`, `_contacts`, `_calendars`, `_emails`, `_visitors` as `'yes'`/`'no'`; `'no'` is a non-empty string. Compare `=== 'yes'` there, or go through a reader that converts (`ws_viewer()`'s `$yes`, `api_owner` `$flag`, `pg_notification_visible_to_user()`). The newer TINYINT rights (`manage_erp`, `manage_workspace`…) come back as `'0'`/`'1'`, which `empty()` reads right.

## What was read clean?
- `validate_user()` (re-reads the row every request, ends a deleted or disabled account's session), `validate_area_access()` (Designer 1 above Manager 2; an unknown area name lets only role 0 through), `no_acl_check()`, `validate_token_field()` (`hash_equals`, strings only), `pg_folder_edit_access()`.
- `initialize_user()`: `USER_ROLE` comes from the row read this request, a disabled account loads none; no role is kept in the session.
- `api.php`: `pg_panel_gate()`; the exempt handlers of `dashboard.php`, `commerce.php`, `content.php`, `system.php`, `software.php`, `explorer.php`, `explorer_side.php`, `notifications.php`, `ai_write.php`, `designer.php` (the `$content_ok` list, `note_save`, `notes_fetch`, `form_fields`) each check session, token and the screen's role or right.
- `pg_session_manager_row()` + `pg_user_row_runs_manager_tools()` (search audits, audit run, search index, job.php): no row is no access.
- Role lookups by `db_value()` (`prototype.php`, `view_sessions.php`, `mfa.php`, the design assistant): a missing row is null and refused.
- Root files whose gate sits after the first POST branch (`connect.php`, `delete_fields.php`, `legacy_to_designer.php`, `parasut_connect.php`, `search_audits.php`, `search_console.php`, `translations_action.php`): each POST branch has its own gate. Delete, duplicate and `*_action.php` files ask the same gate as their list screen; no GET action writes without a token.
- `event_check_in.php`, `save_region_content.php` (designer regions role <= 1), `view_log.php` (deleting follows the Mass deletion setting, as its button), `user_search_action.php`, `add_ad.php` / `edit_ad.php`.

## What was left?
- The "Write with AI" button (`ai_write`) does not ask "May use assistants" (`assistant-right.md` lists where the switch applies); whether it should is a product decision, not changed here.
- The Workspace `ws_*` family was not read: it has hunts of its own.

Related: docs/memory/core/access-control-and-roles.md, docs/memory/core/permission-columns.md, docs/memory/commerce/product-form-upload-field.md
