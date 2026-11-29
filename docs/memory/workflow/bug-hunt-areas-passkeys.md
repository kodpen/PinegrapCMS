---
name: bug-hunt-areas-passkeys
description: Bug hunt area passkeys (2026-11-29, PR #12571): includes/fn/passkeys.php read for the challenge, the origin, the counter and whose key it is; one fault fixed, the rest read clean
---

## What was the area?
- `includes/fn/passkeys.php`: a passkey added to an account and used to sign in, with its callers `passkey.php`, `mfa.php` (verify mode, `pg_mfa_action=passkey`), `index.php` (sign-in with a passkey alone), `account_security.php` (rename, remove) and the mark read by `pg_login_set_device_cookie()`. The two-step hunt (`bug-hunt-areas-two-step-sign-in.md`) had read only the lockout.

## What did it fix?
- A sign-in with a passkey alone refused after the answer was checked (a disabled account, a member's blocked address) left the sign-in mark `$_SESSION['software']['signin_passkey']`. A password sign-in of that account in the same browser within 10 minutes was then named after the passkey on the account page, and removing the passkey ended it. The refusal now drops the mark (`pg_passkey_passwordless_signin()`); test `test_passkey_sessions_refused_signin_leaves_no_mark`.

## What was read clean?
- Challenge: one ceremony per purpose in the session, taken out before the answer is read, so any answer uses it up; refused after 360 s, for a future time, for another account (a second-step ceremony cannot answer a passkey-alone sign-in, which is begun for account 0 and needs user verification). Registration ceremonies are begun only after the password and a code.
- Origin: relying party from `URL_SCHEME` + `HOSTNAME_SETTING`, default port dropped, IDN as the browser writes it; a page opened at another host is refused `host` before any ceremony.
- Counter: written only over the value it was checked against, so of two answers with one counter one is refused; both 0 (synced passkeys) writes without the condition, and the one-use challenge stops a replay.
- Whose key: a second-step answer must name a passkey of the waiting account; a passkey-alone answer must carry the row's user handle; a credential ID already kept for any account is refused at registration; rename, remove and the sessions a passkey opened are scoped to the account.
- E-mailed code: hashed with the account id, 10 minutes, one purpose, fifth miss ends it, five sends an hour per account.

## What was left as it is?
- `pg_passkey_signin_marked()` keeps the mark when another account's token is minted (its test asks for that); its doc comment says any mint takes it.
- A passkey removed between the sign-in's lookup and its counter write still signs in when both counters are 0: a window of one request.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/core/passkey-ceremonies.md, docs/memory/core/passkey-sessions.md
