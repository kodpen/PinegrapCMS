---
name: bug-hunt-areas-first-sign-in
description: Code hunt of a new site's first day (2026-11-29): the "Set up your site" sign-in request and the first-day module read clean; the one fault was #12421's
---

## Which area was it?
- `first-sign-in` (FD1, FD2) of `bug-hunt-areas-10.md`: `includes/install_first_sign_in.php` and `includes/fn/install_first_day.php`, held against `ui/first-day-sign-in.md`, `ui/first-day.md` and `platform/install-site-name.md`.
- `install/index.php`, `includes/fn/install_first_day.php` and `tests/install_first_day_test.php` were in open PRs (#12421, merge train #12444): read, not edited.

## What was found?
- Nothing new. The one fault of the flow, "Set up your site" posting the installer's own form so nobody was signed in, was found and fixed the same day by the `screen-installer` hunt (#12421, `bug-hunt-areas-screen-installer.md`).

## What was read clean?
- The sign-in request: a GET only redirects and keeps the grant; a POST takes the grant out of the session before checking it, requires role 0, then runs the same gates in the same order as the sign-in screen (`index.php`): `pg_mfa_gate()`, `pg_device_limit_gate()`, `pg_login_set_device_cookie()`, `pg_session_sign_in()`.
- The installer and `init.php` share one session (both the default cookie name), so the grant written by the streamed request is seen by the button's request; `functions.php` loads `fn/auth.php` and `fn/mfa.php` there.
- The grant: a 32-character key (`bin2hex(random_bytes(16))`) meets the 32 minimum; the key is compared by `hash_equals()` on its SHA-256; a lapsed hour or a missing field answers 0.
- The site name: `/\s+/u` also folds a no-break space and U+2028 (PHP's `u` turns on Unicode properties), so a name of spaces alone is refused.
- The "Order Shipped" choice: `array('enabled' => '1') + $profile` lets the left key win, so a disabled profile is weighed as if enabled.

Related: docs/memory/workflow/bug-hunt-areas-10.md, docs/memory/ui/first-day-sign-in.md
