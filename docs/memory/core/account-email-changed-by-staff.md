---
name: account-email-changed-by-staff
description: Edit User gives somebody else's account another e-mail: the save's notice names its other sign-in methods and offers to remove them; nothing goes by itself; the API answers a warning
module: user_ways_in
---

## What does the save say?
- When somebody else's account gets another e-mail on Edit User and has sign-in methods beside the password, the save's notice names them and offers to remove them; nothing is removed by itself (architect, 2026-12-25).
- Named by kind and number: each provider's name, how many passkeys, two-step sign-in. Never the connected account's own address.
- Nothing for one's own account, for an address that differs only in letter case or spaces (`pg_email_given()`), or for an account with a password alone.
- It stands on the screen the save lands on: the users list, or Edit Contact after Create Contact.

## What does "Remove the old ways in" do?
- A POST to `edit_user.php` (`pg_remove_ways_in`) with the CSRF token: `pg_user_ways_in_press()` checks the rights, removes the providers, the passkeys, the second step and every session through `pg_signin_ways_in_remove()`, and writes who pressed it to the activity log.
- The rights are those of the buttons in the "Sign-in and Sessions" drawer (`pg_user_ways_in_refusal()`): an administrator any account, others only one below their own role. Without them the notice has no button.
- An account without a password has no button either, as "Disconnect" refuses the last way in: the notice says that it needs a password first.

## Which other ways change an account's address?
- `POST /users/{id}` answers the same sentence in `warning` and removes nothing.
- An assistant's key holds no `users:write`. The Workspace's change of a user's e-mail (`includes/workspace/changes.php`) is a write of its own and says the same sentence where its result is read.

## Where is it built?
- `includes/fn/user_ways_in.php`, loaded with `require_once`. Test: `tests/user_ways_in_test.php`.
- A liveform message with a form in it: the form ends the message's paragraph, so `.alert p.warning:has(+ form)` in `backend.src.css` takes the line between them away.

Related: docs/memory/core/account-email-proven-reset-link.md, docs/memory/core/email-address-moved.md, docs/memory/api/api-users-write.md
