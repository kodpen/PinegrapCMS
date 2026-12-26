---
name: social-sign-in-address-match
description: A person or an account taken by an e-mail address is compared exactly, sign-in providers included; what a provider's tie leaves a member who is not proven
---

## Which account does a verified provider address tie to?
- One whose stored `user_email` equals the reported address apart from letter case and the spelling of its domain, and that has no identity at that provider yet. `pg_signin_match_user()` (`includes/fn/signin.php`) reads the candidate rows, then `pg_signin_same_address_user()` keeps only one that passes `pg_email_address_matches()` (`includes/authentication.php`).
- The same helper decides the password reset address: `pg_password_reset_address_matches()` (`includes/fn/widgets_account.php`) is a wrapper kept for that name ([[account-email-pages]]).

## What does the tie do to the account?
- A member (role 3 or none) whose address was not proven (`user_email_verified_at` 0 or 1) keeps only the provider of this sign-in: the password, a pending set password link, passkeys, the second step (key or setup, recovery codes), every remembered device and session, and the links to other providers go. One notice on My Account names what went. Staff, and an account already proven, are only tied ([[account-email-proven]]).

## What about every other lookup by e-mail?
- The rule: a person or an account taken by an e-mail address is compared exactly with the stored address, through one function. Architect (2026-12-24). In a query `pg_email_address_sql()`, for several addresses `pg_email_addresses_sql()`; on a row `pg_email_address_matches()` ([[email-address-one-spelling]]).
- Letter case and the spelling of the domain do not count, an accent does. Of several rows that differ by an accent the exact one is taken, not the first. No column's collation is changed for it; two address columns are exact themselves ([[address-columns-exact-collation]]).
- It holds for a user name that is an address too: the lookups of the signed-in account by `$_SESSION['sessionusername']` go through the function.

## What if only an address written almost the same has an account?
- It is another person's. Sign-up, a changed address, an order's or a form's auto-registration and a provider's sign-in open or save the new one beside it; each then signs in to its own. Before (#1196) the provider's sign-in and the sign-up forms refused it.
- `signin.php` refuses a verified address nobody matched only while an account has that very address (`pg_signin_address_accounts()`): it is tied to another person at the provider. Its owner signs in with the password and connects the provider from the account page ([[social-sign-in-connect]]).

## Where are the tests?
- `tests/signin_test.php`: the pure decision (`pg_signin_same_address_user()`, `pg_email_address_matches()`), what the tie removes and names (`pg_signin_address_tie_plan()`, `pg_signin_address_tie_told()`) and a source check that `pg_signin_match_user()` uses the exact-match helper.
- `tests/address_compared_exactly_test.php` reads every product file for a comparison of an address column written beside the function; the few left are listed there with their reasons.
