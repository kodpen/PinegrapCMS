---
name: cloudflare-connection
description: The Cloudflare connection: token sealed in connect_apps row "cloudflare", zone in its options, checked and saved on Connections, read by pg_cloudflare_connection()
module: cloudflare_connection
---

## Where is the connection kept?
- In the `connect_apps` row of provider `cloudflare` (`includes/fn/cloudflare_connection.php`): the token sealed in `secret` (`pg_connect_app_save()`), `options` = `zone_id`, `zone_name`, `account_id`, `saved` (Unix time), and `purge_together` once the switch of Cloudflare Tools is touched (`cloudflare-purge-together.md`; a new token or zone keeps it). No schema step; it needs the site's encryption key.
- Since CK2 (plan config-keys-to-settings, `workflow/decisions-made-product-181.md`, `-183.md`): `CLOUDFLARE_API_TOKEN`, `CLOUDFLARE_ZONE_ID` and `CLOUDFLARE_ACCOUNT_ID` are read nowhere and left `data/config(default).php`. No site defined them, so nothing was carried over; a site that still has the lines keeps them unread.

## Who reads it?
- `pg_cloudflare_connection()` (once per request): token, zone, account, saved; null without a row, with a token that cannot be opened, or on a hosted site. `pg_cloudflare_connected()` is the registry row's reader (kind `reader`) and the gate of System tools › Cloudflare Tools (role 0).
- `cloudflare.php` takes its token and zone from it; the head reads the zone's name, plan and state (`cloudflare-tools-page.md`). Not connected: it sends the administrator to Connections › Cloudflare. Hosted (`pg_cloudflare_closed()` = `pg_hosted()`, demo included): it refuses with "Not available on this site: the hosting platform runs its CDN." on the Connections list.

## How is it typed?
- Connections › "Cloudflare", group "Protection and delivery", listed for role 0 only, connected or not (`connections.php`). Boards C to F of `cloudflare-keys-drawing.md`.
- Step 1: the password box "API token" (help: the six permissions) and "Check the token": `user/tokens/verify`, then `zones` (up to five pages of 50). A refused token gets its reason under the box: "Cloudflare does not know this token." for one it does not know, else `pg_cloudflare_answer_reason()`; nothing is stored. An account-owned token (refused as unknown by `user/tokens/verify`) is verified at its account: `cloudflare-account-token.md` (#14239).
- Step 2: the result line "Cloudflare knows this token.", the select "Zone" with the zone matching `HOSTNAME_SETTING` chosen (`pg_cloudflare_zone_for_host()`: the host or a name under it, the longest zone first), "Save". The checked token rides in a hidden field sealed with the site key for 30 minutes (`pg_cloudflare_check_seal()`); leaving the page drops it. Save reads `zones/{id}` with it again, so only a zone the token reads is kept, with its name and account.
- Connected: "Status" shows "<zone> · token saved on <date>" and the rose "Disconnect"; the token box is empty, "Leave empty to keep the saved token"; Save with a new token runs the two steps again. "Where it is used" has "Open Cloudflare Tools".
- Save and Disconnect write a Site Log line ("changed the Cloudflare connection (<zone>)", "removed the Cloudflare connection"), never the token.

## What does a hosted site show?
- The row with no pill, no button and no link, and the muted line "Not available on this site: the hosting platform runs its CDN." (`pg_cloudflare_row_state()` 'closed', state `none`); `?service=cloudflare` goes back to the list.

Tests: `tests/cloudflare_connection_test.php`.

Related: docs/memory/platform/cloudflare-account-token.md, docs/memory/platform/cloudflare-keys-drawing.md, docs/memory/platform/cloudflare-tools-token-refused.md, docs/memory/api/connections-registry-rows.md
