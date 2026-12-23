---
name: rights-changed-while-signed-in-hunt
description: Bug hunt of a person whose rights, role or account change while signed in (2026-12-22): Login as User, waiting sign-ins, renames, deleted accounts' keys; what read clean
module: auth, user_write, mfa
---

## What ends a "Login as User" session?
- It ends on its next request once it could not be opened any more: an operator deleted, disabled or demoted, or the account given a role the operator may not sign in as. Before, a manager signed in as a user became an administrator the moment that user was made one.
- `$_SESSION['software']['login_as_operators']` holds the operators, first to last (an administrator in a manager's account in a user's); `login_as_user.php` sets it, `change_password.php` puts it back, a sign-in of its own clears it.
- `pg_login_as_refused()` (pure) and `pg_login_as_broken()` in `includes/authentication.php`, asked first in `pg_session_token_binding_broken()`, so pages and `get_file.php` both ask. The operator signs in again as themselves. A session from before the list was kept is left alone.

## What ends a sign-in waiting at the second step or the device question?
- The account deleted, disabled, or its password replaced since the record was made: `pg_sign_in_step_refused()` (pure, `includes/fn/mfa.php`), asked by `mfa.php` and `device_limit.php` before anything posted is read. The answer is the sign-in screen's one message. Before, whoever had typed the old password still got in after the reset, for ten minutes.

## What follows a rename?
- The session's username copy, once a request: `member-account-by-session-id.md`.

## What does a deleted account leave?
- No door that opens without a sign-in: `pg_user_doors_close_queries()` leaves its application keys without an owner ("Owner unavailable") and deletes its calendar address and browsers. MySQL 5.7 may give the id to the next account; the key then answered with that one's rights.

## Which mail stopped?
- Privacy requests: the deadline reminder goes to the site's address when the handler is disabled or below manager; they are not offered as a handler either.
- Volunteers: a disabled coordinator gets no more mail about volunteers and their documents.

## What else was fixed?
- Users list: a role changed in its cell passes on the channels of somebody it takes out of the Workspace, as Edit User does.

## What read clean?
- Every panel screen reads the account's row on each request, so a right taken or given counts at the next click; Ctrl+S on Edit Contact and Edit Page after the right went is refused.
- A Workspace channel: gone from the open screen at the next look, with "This channel is no longer open to you."; its files, calls, inbox and queued notifications ask again.
- Device and OAuth tokens, calendar sync and address, push, flows and scheduled messages of a disabled person; Edit User's stale form.

Related: docs/memory/core/login-as-sign-out.md, docs/memory/core/user-disabled.md, docs/memory/core/user-write.md
