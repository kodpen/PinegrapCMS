---
name: install-lock-sign-in-rules
description: The install screen's lock keeps the panel's sign-in rules: a disabled administrator is refused, a second step (or its owed setup) is passed on mfa.php first [decision]
module: mfa
---

## What opens the install screen's lock?
- Owner (2026-12-14): an administrator with a second step set up passes it to open the lock too, and a disabled account cannot open it; the lock keeps the panel's sign-in rules (`workflow/decisions-made-product-232.md`).
- After a right password, `output_install_lock_screen()` asks the pure `pg_mfa_install_unlock_step($disabled, $totp_on, $passkey, $required)` (`includes/fn/mfa.php`): 'refuse', 'verify', 'setup' or 'open'. Only 'open' unlocks the screen by itself, as before.

## What does each outcome do?
- 'refuse' (disabled account): answered and counted as a wrong password, the sign-in screen's neutral answer.
- 'verify' / 'setup': the attempt counter is cleared and `pg_mfa_pending_begin()` (shared with `pg_mfa_gate()`) writes the pending record with send_to the installer and origin `index.php`; the browser goes to `mfa.php`. Its completion signs the administrator in to the panel and sends it back, where `check_if_administrator_is_logged_in()` opens the screen. Cancel there leads to the panel sign-in.

## What is read without init.php?
- The installer has no `MFA_REQUIRED_ROLE` or relying party. `pg_mfa_install_factor_required()` reads `config.mfa_required_role` itself (any value below 99 covers role 0; false before the column or without `pg_mfa_available()`).
- Every kept passkey counts (`pg_passkey_count()`): the installer cannot tell whether a ceremony runs on this host, so it stays on the safe side; `mfa.php` then offers what it can, a passkey or a recovery code.

## Is a signed-in session checked too?
- `check_if_administrator_is_logged_in()` adds `pg_user_enabled_sql()` to both its session query and the upgrade bridge's legacy pair query, so a session (or old remember-me pair) of a disabled administrator no longer opens the screen.

## Tests?
- `tests/install_unlock_second_step_test.php`: the outcomes, their order on the lock screen, the shared pending record, the enabled check.
