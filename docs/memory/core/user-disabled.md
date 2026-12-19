---
name: user-disabled
description: Disabled users (2026.11.0, 11.0.160): user.user_disabled_at, the helpers every sign-in path asks, the gates, the Account enabled switch and its guards (#6186)
module: auth
---

## What is a disabled user?
- `user.user_disabled_at` INT UNSIGNED, 0 = enabled, else the moment it was disabled (a stamp, as `user_created`). Decided in #6186; imported WordPress authors start disabled (`platform/import-wordpress.md`). `user_password_algo = 3` means an external account, not a disabled one.
- A disabled row matches no credential and its content stays.

## Which helpers are there? (`includes/fn/auth.php`)
- `pg_user_has_disabled_at()` probe (bridge-safe), `pg_user_is_disabled($row)` (pure), `pg_user_id_is_disabled($id)`, `pg_user_enabled_sql($alias)` (` AND user_disabled_at = 0`, nothing before the step). `get_file.php` has no `functions.php`: `pg_auth_user_disabled()` in `includes/authentication.php`.
- `create_member_user()` takes `disabled_at`.

## Where is it checked?
- `validate_login()` (falls into the unknown-name branch, dummy verify), `validate_user()` (deleted-account branch: session cleared), `pg_session_signed_in()`, `initialize_user()` (remember-me token, API password, session row), `get_file.php`.
- The install screen's lock and signed-in check: `install-lock-sign-in-rules.md`.
- `forgot_password.php` (same neutral reply), the reset token in `set_password.php`, `get_set_password.php` and the set password widget (`_render_system_widget_set_password()`, which drew the form for such a link before), `shipworks.php`.
- Provider sign-in: `pg_signin_match_user()` and `pg_signin_address_user()` skip it; `pg_signin_reaches_disabled()` makes `signin.php` refuse an identity or address of a disabled account (no link, no second user).
- Passkey lookup (`includes/fn/passkeys.php`), `pg_mfa_screen_complete()` (`mfa.php`), `login_as_user.php`, `includes/api/auth.php` (key owner, `api_load_owner()`), `includes/api/devices.php` (bearer and OAuth tokens).
- Manager tools that sign nobody in read the session's account again: `pg_user_row_runs_manager_tools($row)` (pure, `includes/fn/auth.php`) on `pg_session_manager_row($id)`. Asked by `audit_run.php` (the audit buttons), `update_search_index.php` and the Search and audits JSON gate (`pg_search_audits_gate_allows()`). Before #13429 they checked the role only. Tests: `tests/user_manager_tools_test.php`.
- Workspace flows: no start path, an open run's next box fails, Try on one box refused (`ws_flow_owner_disabled()`, `workspace/flow-disabled-owner-hunt.md`).
- A disabled creator's own scheduled actions and messages wait, the row kept (`workspace/scheduled-disabled-creator.md`).
- The Workspace calendar address (`workspace_ical.php`, `ws_calendar_feed_holder_state()`): a disabled holder gets the 404 of an unknown token; the `ws_calendar_feeds` row is kept, so enabling the account brings it back (#7214).

## What does the user screen do?
- `edit_user.php`: "Account enabled" switch, drawn and saved only with the column. `pg_user_form_may_disable()` (`includes/forms/user_form.php`) refuses one's own account and the last enabled administrator; off revokes remember-me tokens. The last-administrator checks of the screen count enabled administrators only. "Login as User" is hidden for a disabled account.
- "Reset Password & Send Link" is not offered for a disabled account (architect 2026-12-02): `pg_user_form_reset_offer($user_id, $editor_id, $disabled)` (pure: `own`, `disabled`, `offer`); in its place "Enable the account first to send a set password link.".
- `reset_password.php` refuses a disabled account itself with `pg_user_id_is_disabled()` before the password is replaced (a forged post, a page opened before the account was disabled), as `set_password.php` refuses its link. Tests: `tests/user_reset_disabled_test.php`.
- The user list shows a Disabled badge (`includes/fn/user_list.php`).

## What is not covered?
- The list's administrator count still counts disabled administrators (`delete_users.php` asks `pg_user_is_last_admin()`, enabled only).
