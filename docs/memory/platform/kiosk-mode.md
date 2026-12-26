---
name: kiosk-mode
description: kiosk.php: what its query string sets in the session, how logout restarts it (token and kiosk mode required), what of the last visitor the reset removes (cookies, browser storage), the keep-alive
module: kiosk
---

## What does kiosk.php do?
- Without `action` it turns kiosk mode on for the session: `url` (same-origin only, `pg_safe_back_url()`), `inactivity_time`, `dialog_time` (whole positive numbers, else the defaults 30 and 15), `dialog_message`, `continue_button_label`, `logout_button_label`, then redirects to `url` or the site root.
- `action=update_activity` marks activity; `action=logout` signs out or clears the session and sends the visitor back to `kiosk.php` with the non-default values in the query string.
- `get_page_content.php` prints the values as JavaScript variables (`software_kiosk_*`) through `escape_javascript()`. A text the link did not set is kept empty and written by `pg_kiosk_text()` in the language of the page: before, a visitor who chose another language read "Do you want to continue?" in the first one.

## Why must the text parameters be strings?
- `escape_javascript()` returns a non-scalar unchanged. An array (`?dialog_message[]=x`) was stored in the session and printed "Array" with an "Array to string conversion" warning on every page of the kiosk session. Since #5110 a text parameter is kept only when it is a non-empty string (`tests/kiosk_text_parameters_test.php`).

## Why does kiosk.php check the session token?
- A link planted elsewhere signed anyone out with `kiosk.php?action=logout`, and `kiosk.php?inactivity_time=1` put a signed-in session into kiosk mode whose timer signed it out; `logout.php` sent kiosk sessions on before its own token check (#5773).
- Now `action=logout` restarts only a kiosk session, and a signed-in one only with `token` (the kiosk script sends `software_token`); anything else goes to `logout.php`, which asks first. `logout.php` sends a kiosk session on only after its token check, with the token.
- Turning kiosk mode on from a signed-in session without the token shows a confirm form (GET, the link's settings and the token). A kiosk normally starts signed out, and its logout comes back with a fresh session, so the kiosk loop asks nothing.
- `tests/kiosk_text_parameters_test.php` (source pins).

## What does the reset remove from the browser?
- Ending the session alone left the last visitor's cookies and stored data to the next one: favourites, partner code, language, the pass of a guest conversation, votes, form drafts.
- `pg_kiosk_cookies_clear()` (`includes/fn/kiosk.php`) expires every cookie the browser sent whose name starts with `pg_` or `software[`, plus `lsid` and `prefers-color-scheme`, on `/` and `PATH`. A new visitor cookie named `pg_…` needs no line there; one with another name does. Kept: `pg_consent` (the consent answer), `pg_nc`, the session cookie, cookies of others (a proxy's).
- The answer is `pg_kiosk_reset_page()`, not a redirect: it clears `localStorage` and `sessionStorage`, then goes on to `kiosk.php`. The header `Clear-Site-Data: "cache", "storage"` also removes IndexedDB and the service worker, but browsers read it only over https.
- `tests/kiosk_reset_test.php`.

## How does a kiosk stay one overnight?
- Kiosk mode lives in the session, which PHP removes after `session.gc_maxlifetime` (1440 s) without a request; the next visitors then got pages without the timer and were never reset.
- `pg_kiosk_keep_alive_script()`, printed with the `software_kiosk*` variables, asks `kiosk.php?action=keep_alive` every five minutes (a third of a shorter session life). On `restart` (session gone: the computer slept) the page goes to `pg_kiosk_start_url()`, the same settings.

## Why does the kiosk page stop beforeunload listeners?
- A comment being written asks before the page is left. At the time-out nobody answered the browser's question, and the text stayed for the next visitor. `pg_kiosk_leave_script()` holds those listeners back while the warning is open or after Exit; a followed link still asks.
