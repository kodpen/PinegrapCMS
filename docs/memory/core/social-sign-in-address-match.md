---
name: social-sign-in-address-match
description: Social sign-in ties a verified address only to an account with the same address, letter case aside (look-alikes refused, #1196); a member not proven keeps only that provider
---

## Which account does a verified provider address tie to?
- One whose stored `user_email` equals the reported address apart from letter case and the spelling of its domain, and that has no identity at that provider yet. `pg_signin_match_user()` (`includes/fn/signin.php`) reads the candidate rows, then `pg_signin_same_address_user()` keeps only one that passes `pg_email_address_matches()` (`includes/authentication.php`).
- The same helper decides the password reset address: `pg_password_reset_address_matches()` (`includes/fn/widgets_account.php`) is a wrapper kept for that name ([[account-email-pages]]).

## What does the tie do to the account?
- A member (role 3 or none) whose address was not proven (`user_email_verified_at` 0 or 1) keeps only the provider of this sign-in: the password, a pending set password link, passkeys, the second step (key or setup, recovery codes), every remembered device and session, and the links to other providers go. One notice on My Account names what went. Staff, and an account already proven, are only tied ([[account-email-proven]]).

## Why is the SQL lookup not enough?
- `user.user_email` uses an accent-folding collation (`utf8mb4_unicode_ci`): `jane@sirket.com` finds the account of `jane@şirket.com` and the other way round, two different domains. Before, a provider account at the look-alike domain was tied to the other person's account and signed in to it (takeover).
- The installer accepted an administrator address with such letters until every address had one spelling ([[email-address-one-spelling]]), so an old row may hold them; a new one is stored as xn--, which the collation does not fold.
- The collation itself is not changed.

## What does a look-alike get?
- `signin.php` asks `pg_signin_address_refusal()` over `pg_signin_address_accounts()` when nobody matched: `connected` (an account has the very address, tied to another person at the provider) keeps its old refusal; `in_use` (only a look-alike has an account) shows its own refusal screen and log line. Nothing is tied, and no second account is opened beside it: the sign-up forms count a folded address as "in use" too, so one account per address holds.
- The way out for the real owner is signing in with the password and connecting the provider from the account page ([[social-sign-in-connect]]).

## What about other lookups by e-mail?
- Form auto-registration (`custom_form.php`) finds a folded row and only skips registration: the submission is not bound to that account and the contact is not connected. A guest order is linked to the account found by billing address (an owner decision). If either ever gains an exact check, a folded but not exact row must refuse like `in_use`, never fall through to creating an account: a second account folding to the victim's address would make the victim's own reset and e-mail login pick an arbitrary row.
- Duplicate checks on sign-up and profile forms fold too, which is stricter (they refuse). Logins by e-mail still need the password.

## Where are the tests?
- `tests/signin_test.php`: the pure decision (`pg_signin_same_address_user()`, `pg_signin_address_refusal()`, `pg_email_address_matches()`), what the tie removes and names (`pg_signin_address_tie_plan()`, `pg_signin_address_tie_told()`) and a source check that `pg_signin_match_user()` uses the exact-match helper.
