---
name: sign-in-log-line
description: Every completed sign-in leaves one site log line, worded by its road (pg_session_sign_in()); why a visit left one a page; a request without a session signs nobody in (#21124)
---

## What does the site log say about a sign-in?
- One line with the user for every completed sign-in: with a password; with a password, a provider or a remembered browser and two-step verification (which second step); with a passkey; with a provider's name; by a remembered browser; from a reset link; after clearing older devices; a new account; a form's or an order's own account; the installation's last screen (PR #21158).
- Before, the sign-in form (`index.php`) and the sign-up wrote nothing, and a second step wrote two lines.

## Where is it written, and what must a new sign-in path do?
- `pg_session_sign_in($user_id, $username, $road, $detail)` in `includes/authentication.php`: every road passes it. The caller only names its road; `pg_sign_in_log_text()` holds the sentence. A road it does not know gets "user signed in", so none is silent.
- No screen writes a sign-in line of its own. Never put a password, code, token or cookie value into `$detail`.
- Silent on purpose: `goes_on` (a password change keeps the session), `login_as` (`login_as_user.php` names both accounts in its own line), `same_return` (below).
- `tests/sign_in_log_line_test.php` walks the callers and fails on one without a known road, on a second line beside it, and on a file that mints a token without signing in there.
- An application's sign-in (`storefront_customer.php`, team devices) opens no website session and writes its own line.

## Why did one visit leave a "user logged in" line on every page?
- Each page's speed beacon (`page_view.php`) opens no session (`PG_NO_SESSION`, `visitors/page-view-beacon-session-wait.md`). `initialize_user()` found no user in the empty session and made the whole remembered sign-in from the cookie, which nothing kept. The page's own session was fine.
- It also moved `dashboard_layout.signed_in_before` each time, so the dashboard's "since your last visit" figures started at the last page.

## What does a request without a session know about the browser's user?
- Nothing: with `PG_NO_SESSION` the sign-in cookie is not read. An address that needs the user must open the session.

## When is a remembered browser's return a line?
- `pg_auth_token_verify($cookie, $returned)`: when the token was unused for ten seconds, or comes from another address than its last use. The row's update decides it, so of several tabs opened at once one is the return; the others are `same_return` and move no "last visit" stamp either.
- `get_file.php` asks the same function, so a file opened first is the return and the page after it is not.
