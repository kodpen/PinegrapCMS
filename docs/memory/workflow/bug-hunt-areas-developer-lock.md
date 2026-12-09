---
name: bug-hunt-areas-developer-lock
description: Bug hunt of the developer PIN lock (2026-12-09): a User role editor shut out of the locked home page, a blank PIN's dead form; what read clean, what is left
module: auth
---

## Which area was it?
- `developer_lock.php` and `initialize_developer_security()` in `includes/fn/auth.php`: who reaches the lock, the PIN check and its throttle, how long an unlock lasts, the return address, the form token, a missing or blank `DEVELOPER_PIN`, and whether the PIN leaks.

## What was fixed?
- A User role account with edit rights opens `welcome.php`, which the default config locks; the lock screen asked for Manager, so it got "Access denied" on the panel's home for good. The lock now takes `validate_area_access($user, 'user')`: every role a locked page takes; a User without edit rights is still refused.
- An empty or blank `DEVELOPER_PIN` locked nothing, but `developer_lock.php` drew a form with no slots (`' '` even locked pages behind a slot nobody can type). `pg_developer_pin()` reads the constant: trimmed text, `''` for none; both places then say "Developer PIN is not configured." or lock nothing.
- `initialize_developer_security()` read `user_devpasspin` on every request of a signed-in user, site pages too; it now reads it only for a page `pg_developer_page_listed()` names. `pg_developer_page_locked()` compares with `hash_equals()`. Tests: `tests/developer_lock_test.php`.

## What read clean?
- The PIN compare is `hash_equals()`; wrong PINs count on the sign-in throttle before the compare (`waf/waf-login-throttle.md`, 429 when locked). The form carries the CSRF token. The return address is `$_SESSION['filename']`, set only from a `LOCKED_PAGES` file name, never from the request. The PIN is in no page, log line or error; only its length (the slot count).
- Another user on the same browser is not unlocked: the unlock is on each user's row.

## What is left, and why?
- An unlock lasts until the PIN changes: sign-out and a new session keep it, as the legacy design says ("no redirect until Pin code is changed"). Ending it at sign-out is a product change, not a fault.
- The row keeps unsalted `md5(PIN)` of a few digits; a reader of the user table can recover the PIN, but such a reader holds the config too. The API and audit log already leave the column out.
