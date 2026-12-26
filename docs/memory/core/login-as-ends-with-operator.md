---
name: login-as-ends-with-operator
description: A Log in as User session ends when the operator's own sign-in ends: the operator's auth_tokens selector is kept in the session (login_as_selector)
module: auth
---

## When does a "Log in as User" session end by itself?
- When the operator's own sign-in ends: signed out of all devices, a new password, the account switched off, the sign-in row revoked in the session list or out of date. Also when the operator loses the right (`pg_login_as_broken()`).
- `login_as_user.php` keeps the selector of the operator's `auth_tokens` row in `$_SESSION['software']['login_as_selector']`, beside `login_as_operators`. With several operators in a row it stays the first one's, which is the row the browser's cookie names. An operator's session that noted no row gives the one its cookie names.
- A session of this kind without a selector is ended at once: nothing backs it.
- `pg_login_as_token_broken()` (`includes/authentication.php`) reads that row on every request, from `pg_session_token_binding_broken()`. The log says "the operator's own sign-in ended".

## What does it leave alone?
- A query that fails (no `auth_tokens` table yet) ends nothing.
- A renewal: it moves `expires_at` / `last_used_at` of the same row, and no statement renames a selector (only a new sign-in makes a new row). `initialize_user()` renews the row the cookie names, in this session the operator's, so it does not run out during use.

## What must a new sign-in path do?
- `pg_session_sign_in()` clears the selector with the mark. A path that signs the session in again for the same member puts `login_as_selector` back with `logged_in_as_different_user` and `login_as_operators`, as `change_password.php` does.

## Tests?
- `tests/login_as_operator_rights_test.php`.
