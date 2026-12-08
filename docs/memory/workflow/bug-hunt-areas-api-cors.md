---
name: bug-hunt-areas-api-cors
description: Bug hunt area api-cors (2026-12-08): includes/api/cors.php and its callers read; the site's own pages refused at POST /auth/* and non-ASCII hosts refused on save fixed, the rest read clean
---

## What was read?
- `includes/api/cors.php` whole; its callers `api_run()` in `includes/api/bootstrap.php` (answer headers, the OPTIONS preflight, the token-route refusal), `api_fault_cors_headers()` in `includes/api/fault.php`, `api_with_exposed_headers()` in `includes/api/manners.php`, the save and the card of `api_settings.php`; `tests/api_cors_test.php`.

## What was fixed?
- With the list empty (as on every site that never opened the card), a page on the site's own address calling `POST /auth/login`, `/auth/pair`, `/auth/refresh` or `/auth/logout` got 403 `forbidden`: a browser sends `Origin` on a same-origin POST too. Fixed: the own origin passes (`api_cors_own_origin()`, from the configured address, not the Host header).
- `https://bücher.example` typed in "Allowed browser origins" was refused as "not a browser origin". Fixed: kept in its ASCII form, which is what a browser sends.

## What was checked and left as it is?
- A trailing slash (`https://app.example.com/`) is still refused: the test of PR #11170 names it as a path, and the refusal message names the entry, so nothing is lost.
- `http://localhost:3000` and other development servers are refused: only the four fixed shell origins are taken, by design.
- `Vary: Origin` goes only with a listed origin: every API answer is `Cache-Control: no-store`, so no cache can hand one origin's answer to another.
- `null`, `*`, a user part, a path, a query, port 0 or above 65535: refused, and the Allow-Origin is always the normalised listed spelling, never the raw header.
- `X-Pinegrap-Job` is not in the preflight's Allow-Headers: an assistant job calls from a server, not a page.
- An empty list sends no CORS header at all and the OPTIONS 204 stays bare, as before.

PR: bug hunt api-cors.
