---
name: rights-changed-while-signed-in-hunt
description: A person's rights, role or account changed while signed in: what ends a Login as User session and a waiting sign-in, what a deleted account closes, who gets the mail
module: auth, user_write, mfa
---

## What ends a "Login as User" session?
- It ends on its next request once it could not be opened any more: an operator deleted, disabled or demoted, or the account given a role the operator may not sign in as.
- `$_SESSION['software']['login_as_operators']` holds the operators, first to last; `login_as_user.php` sets it, `change_password.php` puts it back, a sign-in of its own clears it.
- `pg_login_as_refused()` (pure) and `pg_login_as_broken()` in `includes/authentication.php`, asked first in `pg_session_token_binding_broken()`, so pages and `get_file.php` both ask.
- `pg_login_as_refused()` keeps the rule of `login_as_user.php`: a change to one is made in both.

## What ends a sign-in waiting at the second step or the device question?
- The account deleted, disabled, or its password replaced since the record was made: `pg_sign_in_step_refused()` (pure, `includes/fn/mfa.php`), asked by `mfa.php` and `device_limit.php` before anything posted is read. The answer is the sign-in screen's one message.

## What follows a rename?
- The session's username copy, once a request: `member-account-by-session-id.md`.

## What does deleting an account close?
- Everything that opens without a sign-in and names the account by its id: `pg_user_doors_close_queries()` (`includes/fn/user_write.php`) leaves its application keys without an owner ("Owner unavailable") and deletes its calendar address and browsers. A new table of that kind is added there, and so is one that holds rows only the person had (`account-own-workspace-rows.md`).

## Who gets the mail?
- Privacy requests: a handler is an enabled account, manager and up (`pg_privacy_request_handler_where()`); without one the deadline reminder goes to the site's address.
- Volunteers: a programme's coordinators, disabled accounts left out.

## What does a role changed in the Users list do?
- It passes on the channels of somebody it takes out of the Workspace, as Edit User does.

## When does a changed right count?
- At the next request: every panel screen reads the account's row on each one, and a Workspace channel's files, calls, inbox and notifications ask again.

Tests: `tests/login_as_operator_rights_test.php`, `sign_in_step_account_changed_test.php`, `session_username_follows_rename_test.php`, `user_delete_doors_test.php`, `user_list_edit_test.php`, `privacy_requests_test.php`, `volunteer_disabled_coordinator_test.php`.

Related: docs/memory/core/login-as-sign-out.md, docs/memory/core/user-disabled.md, docs/memory/core/user-write.md
