---
name: account-email-proven-reset-link
description: The Forgot password link's first proof of a member account's address (user_email_verified_at 0) removes its passkeys, second step and provider links, and says so once on the Set Password screen
module: auth, signin
---

## What does the first proof by the Forgot password link remove?
- Owner (2026-12-15, decisions made, product part 238): when a password is set with the link of the Forgot password mail and the account is a member (role 3) whose `user.user_email_verified_at` is 0 (opened after the upgrade, never proven), its passkeys, its second step (the authenticator key or its setup, the recovery codes) and its links to every sign-in provider (`user_identities`, an old `user_google_id`) go.
- The new password stays. `set_password.php` ends every remembered device and session of the account after any reset, as before.
- Value 1 (counted at the upgrade): nothing is removed; the password changes and the value becomes now. This differs from the provider tie on purpose ([[account-email-proven]]).
- A real time already, staff (Administrator, Designer, Manager), a link the panel issued or the order receipt drew (`pg_set_password_link_proves_email()` false; what Edit User says when it changes the address: [[account-email-changed-by-staff]]), and a site whose upgrade has not added the column: nothing is removed.

## Which other link takes this way?
- The link of "Confirm my address" opened outside the session that asked for it ([[confirm-my-address]]).

## Where is it built?
- The pure `pg_set_password_proof_removes($proves, $verified_at, $role)` (`includes/fn/auth.php`, `tests/set_password_proves_email_test.php`) names what goes.
- `pg_set_password_link_proof_apply($user_id, $proves)` reads the value, removes through `pg_signin_ways_in_remove()` (`includes/fn/signin.php`), the one removal the provider tie uses too, then stamps the address. `set_password.php` calls it right after the write that spends the token, before `pg_post_password_signin()`.
- With the second step gone, `pg_post_password_signin()` signs the person in as for any account without one.

## What does the person see?
- One more notice beside "We have set your password…" (or "Your password has been set…" when no session is opened): "Your e-mail address is now confirmed. Removed from the account, and can be added again later: …", naming only what the account had (`pg_set_password_proof_notice_text()`, names from `pg_signin_ways_in_names()`).
- Nothing extra when the account had none of them. The activity log gets one line naming the account's address.
