---
name: diagnostics-pages-hunt
description: Bug hunt of the panel JavaScript error reports and the System Info page (2026-12-19): what was fixed, what read clean
module: js_errors
---

## What did the hunt fix in the panel error reports?
- Tokens joined by `_` or `-` (`sk_live_51H…`, a JWT's signature, a UUID, a session id) and `token=…` outside a query string survived the fold and reached Site Log and the problem report. `pg_js_error_fold_message()` folds them (`core/panel-js-errors.md`).
- On a site served on a port (`localhost:8080`, a Docker dev site) every own script counted under the host name alone, `localhost`: `pg_js_error_source()` compared the script's host with HTTP_HOST, port included. Now without the port.
- In a store full of 200 faults each seen twice, a new fault was dropped the moment it was counted and never shown. `pg_js_error_merge()` keeps what `pg_js_error_pick()` keeps: the newest faults hold a fifth of the places, so a second new fault no longer drops the first, and the card and the problem report show them too (#16616).
- Site Log or the problem report could read the file while a report rewrote it and show no errors: `pg_js_error_read()` takes a shared lock.
- A message in three-byte letters (Chinese, Thai), which Chrome repeats at the top of the stack, made a body over 4 KB, and the collector's 413 lost it; the listener in `backend.src.js` cuts the stack, then the message.

## What read clean?
- The collector's refusals (405, 400, 413, cross-site 403, signed-out 401, token 403, the session cap 429) and the session cap held under two requests at once (the session lock).
- The store's lock on write, the 30-day and 200-signature caps, the 300-character message, Turkish letters kept as UTF-8, e-mail, IP, URL, path and licence-key folds.
- Site Log's card and Clear button: role 0 only for both, the Clear form leaves the "Show Error Logs" switch.
- `si.php`: off, signed-out goes to sign-in, roles 1–3 get 403, both answers `no-store` and `noindex`; `?part=php` behind the same gate; System tools lists it by the same rule; the switch's save writes a Site Log line; the database error page's checks print no version or path and survive a lost connection.
