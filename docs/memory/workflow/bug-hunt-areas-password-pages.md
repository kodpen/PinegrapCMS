---
name: bug-hunt-areas-password-pages
description: Bug hunt of the visitor password pages (2026-12-06, #13906): forgot, reset, set and change password; four fixes, what read clean, what is left
module: auth
---

## Which area was it?
- The visitor password pages: `forgot_password.php`, `get_forgot_password.php`, `reset_password.php`, `set_password.php`, `get_set_password.php`, `change_password.php`, `get_change_password.php`, the set password and forgot password widgets they serve, and their tests. PR #13906.

## What was fixed?
- The forgot password form's send_to (the widget's redirect page, a `?send_to=`) was read and dropped: the reset link now carries a same-site path other than the home page (`pg_password_reset_link()`), so the set password page leads back there.
- Two posts of one reset link sent together both set a password and signed in: `set_password.php`'s write names the token, and a post whose write changed no row answers as an invalid token.
- A refused post on the classic set and change password screens printed the typed passwords back into the HTML (prepare() fills a password field from the session): every way back calls `pg_password_fields_clear()`. The widgets never refilled them.
- The set password widget drew the form for a disabled account's link (no `pg_user_enabled_sql()`), and the post was then refused.

## What read clean?
- The token: 16 random characters stored as SHA-256, 24 hours, cleared on use, replaced by a new request, cleared by a password change; the link is built from `HOSTNAME_SETTING` and mailed secret to the stored address.
- One answer for every address on forgot password, rate limited before the lookup; send_to and return_to pass `pg_safe_redirect_path()`.
- CSRF tokens on every handler; set and change password revoke all remember-me tokens and API devices and mint one for the browser; reset-link sign-in refuses an account with a factor or a blocked address; the change password throttle.
- Referer: the site sends `strict-origin-when-cross-origin`, so the `?k=` address leaves the site as its origin only.

## What is left?
- Nothing for a decision.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/workflow/bug-hunt-areas-member-accounts.md, docs/memory/core/user-disabled.md
