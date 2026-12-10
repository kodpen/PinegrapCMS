---
name: bug-hunt-areas-oauth-server-rules
description: The bug hunt of the OAuth server's rules, server helpers and Connected applications (rules.php, server.php, connected_apps.php), 2026-12-10, #14832: two faults fixed, what read clean
---

## Which area was read?
- `includes/oauth/rules.php`, `includes/oauth/server.php`, `connected_apps.php`, `tests/oauth_test.php`, `tests/oauth_connected_apps_test.php`. `oauth.php`, `authorize.php` and `endpoints.php` were read only where they call these rules (another hunt held them).

## What was fixed?
- A redirect host with a non-ASCII letter, a full-width dot or a percent-escape was accepted, so the consent screen's "Answer goes to" could read `claude.ai` while the browser went elsewhere: `pg_oauth_redirect_uri_is_acceptable()` now asks for an ASCII host (`api/api-oauth-client-compat.md`).
- The PKCE patterns ended in `$` without `D`: a challenge or verifier with a line break after it passed the format check. Both use `/D` now.

## What read clean?
- Redirect matching: exact strings; loopback by path and query only, as documented; user part, fragment, backslash, `?@` and `;@` tricks, dangerous schemes refused.
- PKCE S256 only, `hash_equals`; the scope string, refresh narrowing (`pg_oauth_refresh_scopes()`), `pg_oauth_access_scopes()`: never wider than the consent within the ceiling and the person's rights.
- CIMD: https id without query, fragment, user or dot segments, ASCII only; read only on the consent screen through `api_http_request()` (address check, pinned IP, no redirects, 5 KB, 30 reads an hour); the document must name its own address; `client_id` column binary, so case variants are separate clients.
- Codes: hashed, bound to client, redirect and challenge, 60 s. Ending a connection deletes its `api_devices` row; a disabled client's tokens are refused per request.
- Connected applications: own rows only (owner in the query), CSRF token checked, names escaped in cards, confirm text and notice.

## What was left?
- Nothing became an issue. A bracket-less IDN host in a private app scheme is not checked: the scheme, not the host, picks the receiving app.
