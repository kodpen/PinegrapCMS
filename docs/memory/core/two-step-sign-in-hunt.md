---
name: two-step-sign-in-hunt
description: Bug hunt of two-step sign-in (2026-12-15): the second step's way back to a designed login page and the account page's recovery code field fixed; what read clean
module: mfa
---

## Which area was it?
- `mfa.php`, `account_security.php` (the `mfa_*` actions), `get_login.php`, the sign-in completion of `index.php`, `membership_entrance.php`, `registration_entrance.php`, the remember-me branch of `initialize_user()`, and in `includes/fn/mfa.php` the codes, setup, verify, recovery and account section. `tests/mfa_sign_in_hunt_test.php`.

## What was fixed?
- A sign-in posted from a designed login page (login widget) came back to the classic sign-in screen on Cancel, when its second step ran out, and when the account was disabled while it waited. It now goes back to that page (`pg_mfa_back_path()`, `two-step-sign-in-expiry.md`).
- On the account page, turning two-step off while the site cannot read authenticator keys takes only a recovery code, but its field opened the phone's number pad. `pg_mfa_account_code_field()` draws that field without `inputmode="numeric"`; the app code fields keep it.

## What read clean?
- TOTP: RFC 6238 vectors, one step of drift each way, a step at or below `last_step` refused, the step moved by a conditional UPDATE shared by `mfa.php`, the account page and `/auth/login`.
- Recovery codes: hashed, spent by `used_at = 0` with the affected-row count; new codes with a TOTP code never spend one (`pg_mfa_verify_totp()`).
- Setup: the key waits in `pending_secret` and becomes the factor only after its first code; `enabled_at = 0` in the confirm.
- The second step: attempt limits, session id renewed at the gate and at sign-in, remember-me and `send_to` carried in the record, device limit after the code, disabled account refused, passkey and SMS branches.
- Turning off: password and code, other sessions and API devices revoked, this browser's token kept.
- Every sentence goes through `lang()`; `check_lang.php` passes.

## What was left?
- The Remember Me box is not ticked again after a run-out step (the account name is); the classic screen ticks it from the `remember_me` cookie.

Related: docs/memory/core/two-step-sign-in.md, docs/memory/workflow/bug-hunt.md
