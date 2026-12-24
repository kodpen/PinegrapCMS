---
name: sign-in-sessions-hunt
description: Bug hunt of sign-in sessions (2026-12-17): token binding, device limit, remembered sign-in, log in as, guest flag, social sign-in; what was fixed, what read clean, what is left
module: auth
---

## Which area was it?
- `initialize_user()`'s binding block and remember-me branch, `pg_session_token_binding_broken()`, `pg_auth_token_verify()`, `logout()`, `logout.php`, `login_as_user.php`, `device_limit.php`, `view_sessions.php`, the session actions of `account_security.php`, `get_file.php`'s own sign-in, `signin.php` and the connect, match and failure parts of `includes/fn/signin.php`.

## What was fixed?
- A sign-out revoked only the cookie's selector: a bound session whose browser no longer sent the cookie kept its token row. `logout()` now revokes the session's binding too, and the cookie's token only when its validator verifies (`pg_logout_token_plan()`, `session-token-binding.md`).
- The quiet bind no longer mints a token in a "log in as" session.
- Tests: `tests/sign_in_sessions_hunt_test.php`.

## What read clean?
- Binding: revoked, expired, foreign and mismatched rows end the session on pages and in `get_file.php`; `hash_equals()` on validators, connect tokens and the logout token.
- Remembered sign-in: disabled, blocked and owed-factor refusals on both paths.
- Log in as: CSRF token, role ladder, disabled target refused, mark cleared by a later sign-in.
- Device limit: evictions spare locked sessions; `view_sessions.php` hides higher roles' selectors and refuses their actions.
- Social sign-in: state used once and timed, `iss` and claims checked, exact address match, connect refused while signed in as another user, every redirect through `pg_safe_back_url()` or `pg_safe_redirect_path()`, failure card escaped.

## What is left?
- A remembered token is not rotated on use; binding relies on a stable selector.
- A sign-in without Remember Me whose PHP session expires leaves its token row until it expires, counted by the device limit (`pg_device_session_ttl()` says why).
- A row past `expires_at` goes only by a chance sweep, so every list leaves it out; My Account's lists showed such devices as signed in until PR #19708 (`pg_account_devices()`; this browser always stands there, and alone it gets "No other device is signed in to your account.", in the widget by the condition `only_this_device`, which a widget saved earlier does not have).
- "Sign out of all devices" in a "log in as" session also signs the operator out.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/core/login-as-sign-out.md
