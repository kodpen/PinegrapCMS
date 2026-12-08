---
name: bug-hunt-areas-connections-unsplash-cloudflare
description: The bug hunt of the Unsplash key and the Cloudflare token and zone on Connections (CK1, CK2), 2026-12-08, PR #14231: one text fault fixed, issue #14239, what read clean
---

## Which area was it?
- The Unsplash and Cloudflare rows and pages of `connections.php` (their writes and pages), `includes/fn/unsplash.php`, `includes/fn/cloudflare_connection.php`, their rows in `includes/fn/connections_registry.php` and `includes/fn/connections_screen.php`, the Cloudflare parts of `cloudflare.php`, the System tools entry in `includes/settings/registry.php`.
- `cloudflare.php` and `cloudflare_connection.php` were read only: the open CK4 PR #14230 holds them.

## What was fixed?
- After Save on Cloudflare's page the Turkish notice read "Cloudflare anahtarı kaydedildi." (a key) while the page calls it "API token": the string "The {var:1} token was saved." is Figma's too, whose Turkish is "anahtar". Cloudflare now has its own "The Cloudflare API token was saved." (`connections.php`).

## What became an issue?
- #14239: an account-owned API token is refused as "Cloudflare does not know this token.": `pg_cloudflare_check_token()` asks only `user/tokens/verify`, which answers user tokens. Held file, so not fixed here.

## What was opened on a sandbox and read clean?
- Light and dark, 1,440 and 390 px: the two rows, both pages not connected, a refused key or token, Unsplash connected and disconnected, Cloudflare step 2 (zone matching the host chosen), connected, an empty Save keeping the token, a new token checked while connected; the hosted site (one muted line, `?service=cloudflare` back to the list) and Unsplash on a demo site (the refusal note). No PHP warning, no console error.
- Cloudflare's API was stood in by a local server for step 2 (a temporary base address, not committed); the real API answered a made-up token with the refusal the page shows. No live token was at hand.
- Read clean: the role gates (Unsplash 0 to 2, Cloudflare 0, both on write and page), the 30-minute sealed check, the zone re-read at Save, the zone chosen for a host, the row state and the registry readers, the token never in a box, notice or Site Log line, no form field kept in the session.

## What was seen and left?
- The row reads "Connected" from the stored row only; a token revoked at Cloudflare shows only on Cloudflare Tools (`cloudflare-tools-token-refused.md`).
- On a connected site reached with `from=` (a Site Settings card), checking a new token would go back to the card before step 2 (`pg_connections_back_due()`); no link leads to the page with `from=` today.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/platform/unsplash-access-key.md, docs/memory/platform/cloudflare-connection.md
