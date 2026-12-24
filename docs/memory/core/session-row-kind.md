---
name: session-row-kind
description: auth_tokens.kind (11.0.352): which code reads only website sessions (kind web), which reads every row of the person, how each works before the upgrade step, what the customer sign-in step finds
module: auth
---

## What does `auth_tokens.kind` say?
- What a row is for: `web`, a website session (the `software[auth]` cookie), or another kind, the storefront API's `customer` token (`plans/storefront-api-customer-token.md`). Step 11.0.352, index `idx_user_kind (user_id, kind)`; every row from before is `web`. Decision: `workflow/decisions-made-schema-85.md`.
- `pg_auth_token_create()` does not name it: a website session takes the default, so the INSERT works before the step too.

## Which readers want a website session only?
| Reader | How |
|---|---|
| Cookie sign-in, `pg_auth_token_verify()`; a session's own row, `pg_session_token_binding_broken()` and `initialize_user()` | `SELECT *`, then `pg_auth_token_row_is_web()` |
| Device limit: count, eviction, "over the limit" rank | `pg_auth_token_web_sql()` |
| Sessions screen: list, counts, Lock and Unlock, live notification devices | `pg_auth_token_web_sql()` |
| The browser two-step changes keep signed in (`pg_mfa_revoke_other_sessions()`) | `pg_auth_token_web_sql()` |
| Possible false positives on the Firewall Log | `pg_auth_token_web_sql()` |
| Firewall, a staff member's address before a ban: `waf_address_has_staff_sign_in()` | its own `kind = 'web'` |

## Which take every row of the person?
- Sign out everywhere, password change and reset, account deletion (`pg_auth_token_revoke_user()`), sign out of one row by its selector, the expired-row sweep, privacy erasure and export.
- The session lists of My Account (classic and designed, `pg_account_devices()`) and Edit User, each without the sessions whose time is over (`expires_at`): a customer session is a row there, named by its application, never locked, so "Sign out of all devices" and "Sign out all sessions" are drawn for it too.
- The blocked e-mail list on Settings: it asks who holds a live row in order to end it, so a person with only a customer token is found too.
- A removed passkey, and a two-step rule that newly covers an account: the rows go whatever their kind.
- A lock (`pinned`) spares a website session only: `pg_auth_token_unpinned_sql()` lets a row of another kind go even with `pinned = 1`, and `pg_auth_token_pinned()` never calls one locked.

## What happens before the upgrade step has run?
- The files arrive first, and a database can be restored from an older backup. The sign-in reads take the whole row, so no column is named and no probe is asked; a row without `kind` is a website session.
- The lists ask `pg_auth_tokens_have_kind()` (schema cache) and leave the condition out.
- `waf.php` has no schema cache: it names the column, and asks again without it only when the database answers "unknown column" (1054). One query a slot once the step has run.

## Was it checked on a running site? (#18848)
- Sandbox, before and after the step (run twice): sign-in with and without "Remember me", the cookie alone, the lists, the device limit (soft and strict), sign out everywhere, password change, account deletion, the firewall's question; after it with `customer` rows put in beside. Tests: `tests/session_row_kind_test.php`.

## Who checks a customer row?
- `pg_auth_token_verify()` refuses it and leaves it untouched; `includes/api/storefront_session.php` has the check of its own (`api/api-storefront-customer-token.md`).

Related: docs/memory/core/session-token-binding.md, docs/memory/core/device-limit-and-session-sign-out.md, docs/memory/waf/waf-offence-fold-and-staff-address.md
