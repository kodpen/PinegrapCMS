---
name: sign-in-cookie-per-install
description: An install in a subfolder keeps a sign-in of its own: the name and path of its sign-in cookie, the one reader and writer, and how a sign-in from before the update is taken over
module: sign_in_cookie
---

## Which sign-in cookie does an install use when several share a host?
- Its own, by the rule of the session (`session-per-install.md`). In a subfolder it is `software[auth_<ten letters and digits>]` on the folder's path; at the root of the host it stays `software[auth]` on `/`.
- So a sign-in or a sign-out at one install leaves the others as they are.
- Where a rewrite hides the folder, the name is still the install's own and the path is `/`.

## How does code read or write it?
- Only through `includes/fn/sign_in_cookie.php`: `pg_sign_in_cookie()` reads the value ('' for none), `pg_sign_in_cookie_selector()` its first half, `pg_sign_in_cookie_set()` writes, `pg_sign_in_cookie_clear()` removes. No other file names `software[auth]` or touches `$_COOKIE['software']['auth']`; `tests/sign_in_cookie_test.php` checks it.
- `pg_sign_in_cookie_sent()` only asks whether a request carries any sign-in cookie, for the page cache.
- The module loads without `functions.php`, as `get_file.php` uses it.

## What happens to a sign-in from before the update?
- Nobody is signed out while "Allow Remember Me" is on in Site Settings (with it off a cookie opens no session, and in a subfolder people sign in again once). When the install's own cookie did not come and `software[auth]` did, its token is looked up in this database; a valid one is issued again under the install's own name. One that matches no row here is another install's: neither taken nor cleared.
- The new cookie lasts until the browser closes, as the token does not say whether "Remember me" was ticked. The one of before stays in the browser for as long as it was given, so a remembered browser is taken over again after it was closed.
- An install in a subfolder clears `software[auth]` only when its token is in this database: at a sign-out, and when a new sign-in replaces it. It never writes it.
- This read goes out together with `session_payment_bridge.php` when the next version opens.

## Which cookies are still the host's?
- The others keep their names and `/`; none of them signs anybody in.
