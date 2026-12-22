---
name: visitor-blocks-cookies-hunt
description: Bug hunt with cookies or browser storage refused: which sentence a refusal gives, why navigator.cookieEnabled is no test, what read clean, what was left in held files
module: request_scheme, data_site
---

## Which sentence does a refused token give?
- `pg_session_refusal_message($_COOKIE)` (`includes/fn/request_scheme.php`): with no cookie at all, that cookies are needed and, inside another site, that the page be opened in its own window; else that the session has expired and the page needs a reload. A reload never helps the first visitor, and that was all the small endpoints said.
- Used by the site chat (`pg_chat_handle_site_action()`), `wishlist.php`, `comment_like.php`, `comment_own.php`, `stock_notify.php`, `address_suggest.php`, `sms_code.php`, `track_shipment.php`, `passkey.php` (second argument: "sign in again"), `application_juror.php` and `pg_data_rows_token_refused()`. A new endpoint that checks a token uses it too.
- Why is any cookie proof? The site sets several (`pg_ret`, the session), so one that arrives means the browser keeps cookies and only the session was lost.

## How does a script know that cookies are refused?
- It writes a cookie and reads it back, then deletes it (`pg_cookie_test`). `navigator.cookieEnabled` is **true** in Chromium with every cookie blocked, and in a frame of another site (measured on 159): never use it.
- The server alone cannot tell on a first request: a page from the page cache sets no cookie, so a good first request may come without one. `add_to_cart.php` refuses only when the script says so (`cookies: false`) and no cookie came.

## What did it fix?
- The add-to-cart script (`add_to_cart.src.js`, twin `.min.js`): each press said success, the cart stayed empty and an order nobody could reach was written. Now code `cookies`, the message in an alert, no order.
- The favourite heart filled and emptied again; now it stays hidden.

## What read clean?
- With cookies blocked: sign-in, sign-up, forgotten password, custom forms, the order form and the product page's form name the cookies; no page loops.
- With storage throwing or full: no uncaught error on the 16 site pages walked; form drafts, theme switcher, chat and the notice are guarded.
- After "Reject all" only the necessary cookies are written.
- Other sites may not frame a page unless the site allows it (`X-Frame-Options: SAMEORIGIN`).

## What was left?
- Faults in files another PR held are `bug` issues: `validate_token_field()` and `require_cookies()` ask only for the session cookie, booking, site chat, and unguarded `localStorage` in the panel's page head and the instalment choice.
- Accepted: the cookie notice comes back on every page when its answer cannot be kept.
