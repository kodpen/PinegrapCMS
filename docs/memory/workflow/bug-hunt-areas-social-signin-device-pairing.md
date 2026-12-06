---
name: bug-hunt-areas-social-signin-device-pairing
description: Code hunt of social sign-in (Google, Microsoft, Apple) and device pairing (2026-12-04, #13210): three faults fixed, what read clean, the pairing screen on a sandbox
---

## Which area was it?
- `signin.php`, `google_auth.php`, `includes/fn/signin.php`, the Connected sign-ins buttons and disconnects (`account_security.php`, `edit_user.php`); `device_pairing.php`, `includes/api/pairing.php`, `api_auth_pair()`.
- Held against `core/social-sign-in*.md`, `core/email-block-list-sign-in.md` and `api/api-device-pairing.md`. Return addresses, two-step sign-in and passkeys were hunted before and left out.

## What was found and fixed?
- A member whose stored address was on the e-mail block list still signed in with a connected provider account that reported another address: only the reported address was asked. Now `pg_signin_blocked_address()` asks both (not for a Connect), and a refusal on the stored address names the account, not the reported address.
- An account opened by a provider sign-in sent no notice to the Registration e-mail address, which a sign-up through the form sends. The form's notice is now `pg_member_registration_notice()` in `includes/fn/auth.php`, called by both, after the session is signed in (the notice reads it).
- The disabled-account refusal said "You signed in to Microsoft as , but ..." when the provider reported no address (Microsoft sends none without the optional claim).

## What was read clean?
- State: one use (taken out of the session before checking), five pending at most, 15 minutes, a missing one says why; a cancel at the provider shows its notice; `iss` checked; nonce and PKCE.
- Matching: identity first, a disabled holder refused without naming the state, unverified addresses never tie, look-alikes refused, membership hand-over keeps the number check and spends the pending record.
- Connect: per-session token with `hash_equals()`, impersonation refused at both ends, an identity held elsewhere never taken over. Disconnect: CSRF, the last way in refused and its button hidden, Edit User's role rule.
- Pairing: code shape before hashing, HMAC storage, 300 s, once (conditional UPDATE), the application checked before the code is spent, disabled or deleted owners refused, failures counted per address, ten codes an hour, codes forgotten with "sign out everywhere".

## Which screen was opened?
- `device_pairing.php` on a sandbox with a device application added, at 1,440 and 390 px, before and with a code: the 260 px QR fits a phone, no horizontal scroll, no PHP notice, no console error.

Related: docs/memory/core/social-sign-in.md, docs/memory/api/api-device-pairing.md
