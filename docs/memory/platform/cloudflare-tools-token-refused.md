---
name: cloudflare-tools-token-refused
description: Cloudflare Tools stops calling Cloudflare once the API token itself is refused (HTTP 401 or a token-unknown code) and shows one reason with a link to Cloudflare's API Tokens page (#13082)
module: cloudflare_tools
---

## When does the screen stop calling Cloudflare?
- When an answer says the token itself is refused: `pg_cloudflare_token_rejected()` (HTTP 401, or code 1000, 6003, 6111, 9109 with "Invalid access token" or no message, or "Invalid access/API token" in a GraphQL error). Checked by `cf_token_refusal()` in `cloudflare.php`, which `cf_request()` and `cf_graphql()` both pass their answer through.
- After that every later `cf_request()` / `cf_graphql()` of the request returns the kept refusal without sending. Before #13082 one view sent about ten refused calls (DNS, five settings, zone, audit, firewall, three analytics, cache rules) and ran the first live beta site into Cloudflare's rate limit.
- Code 9109 with "Unauthorized to access requested resource" is a valid token without one permission (an audit log read with a zone-only token) and does not stop it (#13452): before, it stopped the firewall, analytics and cache rule reads and said the token was unknown.
- A 403 does not stop it: a valid token without one permission (DNS, Zone Settings, Analytics) still gets the other reads, each section with its own reason.

## What does the page show then?
- One form error: the reason (`pg_cloudflare_answer_reason()`, e.g. "Cloudflare does not know the API token. Save a new one on Connections › Cloudflare.") and the link "Open API Tokens on Cloudflare" (`https://dash.cloudflare.com/profile/api-tokens`). The DNS and setting errors are replaced by it, the analytics note is left out.
- A 401 always gets the "does not know the API token" sentence: a made-up token is answered 401 with code 10000 on most reads, which elsewhere means a missing permission.
- The switches are drawn disabled as unread, the audit and firewall tables show the same reason in their row, the WebP cache rule card "Could not be read".
- The token is typed on Connections › Cloudflare and kept in the database (`cloudflare-connection.md`); a new one is saved there.

Pinned by `test_cloudflare_token_rejected_stops_the_reads` in `tests/cloudflare_failed_reads_test.php`.

Related: docs/memory/platform/cloudflare-tools-failed-reads.md, docs/memory/platform/cloudflare-connection.md
