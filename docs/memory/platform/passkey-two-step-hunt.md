---
name: passkey-two-step-hunt
description: Bug hunt of passkeys and two-step sign-in end to end (2026-12-17): reset link and owed setup, device notifications after passkey and rule sign-outs fixed; what read clean, what was left
module: passkeys
---

## Which area was it?
- `passkey.php`, `includes/fn/passkeys.php` (ceremonies, e-mailed code, register, sign-in check, passwordless, remove, sessions), `mfa.php`, `account_security.php` (the `mfa_*` and `passkey_*` actions), the reset link (`set_password.php`, `pg_post_password_signin()`), `device_limit.php`'s second-step check, Settings › Security's two-step rule save, `/auth/login` (`includes/api/resources/account.php`). The parser itself: `core/webauthn-parse-hunt.md`.

## What was fixed?
- The Forgot password link signed in an account whose role requires two-step and that had none set up, so the setup the sign-in screen asks for was skipped. `pg_post_password_signin_refusal()` takes `$factor_owed` (`pg_mfa_required_for_user()` without a factor) and answers 'factor': the password is set and the person signs in, where `pg_mfa_gate()` sends them to setup.
- Removing a passkey, the two-step reset and raising the two-step rule deleted `auth_tokens` rows directly, so the browsers signed out kept their device notifications. They now go through `pg_auth_token_revoke_selectors()` (`includes/fn/auth.php`), one `pg_auth_token_revoke()` per token.
- Tests: `tests/passkey_two_step_hunt_test.php`.

## What read clean?
- Ceremonies: one per purpose, taken before the answer is read, bound to the account, 360 s; a second tab's options replace the first (its answer reads `challenge`); the same authenticator twice is excluded in the options and refused as `duplicate` by the hash and the unique key.
- Adding: password and code (TOTP or recovery) or the e-mailed code, through the MFA counter and the sign-in throttle; the e-mailed code is hashed, bound to account and purpose, 10 min, five wrong guesses end it, five mails an hour.
- Second step: passkey answers count against `pg_mfa_attempt_blocked()`, the passkey must be the pending account's, disabled-while-waiting refused, run-out step back to its origin.
- Passwordless: user verification required, disabled and blocked accounts refused, 30 tries per address, the session mark dropped on a refusal.
- Removing the last passkey of an account without TOTP removes its recovery codes; self-disable keeps passkeys; `/auth/login` refuses a passkey-only account (`mfa_unsupported`) and an owed setup; api.php and ShipWorks count a passkey.

## What was left?
- Removing the last passkey of an account without TOTP turns its second step off but signs out only that passkey's sessions, while turning TOTP off signs out every other device; not changed without a decision.

Related: docs/memory/core/passkey-sessions.md, docs/memory/core/two-step-sign-in.md, docs/memory/workflow/bug-hunt.md
