---
name: account-email-proven
description: user.user_email_verified_at (11.0.324, #15457): when an account's e-mail address was proven (0 not, 1 counted at the upgrade, a time) and what a provider sign-in tie does with it
module: signin, auth
---

## What does the column hold?
- `user.user_email_verified_at` (INT UNSIGNED, step 11.0.324 of 2026.11.0): 0 the address was never proven, 1 the account existed before the step, a later value the time a sign-in provider vouched for the address.
- Owner (2026-12-15, `workflow/decisions-made-schema-68.md`): a column; accounts that exist at the upgrade count (1); the password goes at the first provider sign-in that ties by address.
- The step adds the column with default 1 (every row there reads 1), then changes the default to 0 without an UPDATE: a rerun finds both done and accounts opened in between stay 0.
- Code probes it with `pg_user_email_verified_at_column()` (`includes/fn/auth.php`); before the upgrade nothing reads or writes it.

## Who writes it?
- `pg_user_email_verified_stamp($user_id)` (now; support requests follow, [[support-request-follows-address]]): an account opened by a provider sign-in (`pg_signin_create_member()`), a membership activated through a link to that very address, or with one a provider vouched for (`pg_member_activate_write()`), a Connect whose verified provider address is the account's own (`pg_signin_connect_finish()`), and the tie by address below.
- `set_password.php`, once the password is saved, when the link came from the Forgot password mail: the pure `pg_set_password_link_proves_email($token, $user_id, $issued_at, $key)` says yes for its random 16 character token. What that first proof removes from a member account: [[account-email-proven-reset-link]].
- "Confirm my address": [[confirm-my-address]].
- Not proof: a link `pg_set_password_link_issue()` stored (Create User, an import, Reset Password & Send Link, the order receipt) is the signed 64 hex token and proves nothing.
- Back to 0 with every change of address but letter case: `pg_user_reset_link_clear_sql()`, in the reset link's SET ([[reset-link-revoked-on-change]], [[old-address-told]]).

## What does a provider sign-in tied by address do?
- `pg_signin_match_user()` ties the identity, then `pg_signin_address_tie_apply()` follows the pure `pg_signin_address_tie_plan($verified_at, $role)` (`tests/signin_test.php`):
- Value 0 or 1, member (role 3 or none): only the provider of this sign-in stays a way in. `pg_signin_ways_in_remove()` empties the password (algo 3), ends the pending set password link, removes the passkeys, the authenticator key or its setup and the recovery codes (`pg_mfa_reset()`), every other provider link (`user_identities`, an old `user_google_id`), and last every remembered device and session.
- The value becomes now. Done also when the account had none of them.
- Owner (2026-12-15): every other way in is removed, not only the password.
- Value 0 or 1, staff (role 0-2): nothing is removed; the value becomes now.
- A real time already: ties as before, nothing changes.
- Without the column (upgrade not run): a member is treated as 0 and nothing is written.

## What else reads it?
- An order's auto-registration links a guest order to the account with the billing e-mail only when the value is above 0; otherwise the order stays a guest order (`commerce/order-completion-account.md`).
- A submitted form's rights by e-mail address, through `pg_proven_email_address()` ([[submitter-email-access]]).

## What does the person see?
- When the tie removed a password, passkeys, two-step sign-in or other provider links, `pg_signin_address_tie_notice()` (called in `signin.php` before the second step, so it survives it) leaves one notice on the `my_account` messages and lands on the My Account page instead of `send_to` (unchanged when the site has no such page).
- The notice names only those the account had (`pg_signin_address_tie_told()`), says each can be added again later, and, when the password went, points to the forgotten password e-mail.
