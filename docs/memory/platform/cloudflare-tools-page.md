---
name: cloudflare-tools-page
description: Cloudflare Tools (cloudflare.php) since CK3 and CK4: one column of five cards, the zone in the head, DNS Records folded per person and then not read, what left the page
module: cloudflare_tools
---

## How is the page laid out?
- One centred column (`pg-measure-edit pg-measure-single`), no status column, no save bar: each switch and button posts its own form. Boards G and H of `cloudflare-keys-drawing.md`; owner's choice in `workflow/decisions-made-product-183.md`.
- Head: "Cloudflare Tools", under it the zone's name, its plan and its state (`pg_cloudflare_zone_line()`, read once from `zones/<id>`; a failed read keeps the zone name saved on Connections). Toolbar: "Connection" to Connections › Cloudflare (`connections.php?service=cloudflare`).
- Cards in order: "Traffic", "Cache", "Images", "Protection", "DNS Records".

## What does each card hold?
- "Traffic": the five figures (Requests, Unique Visitors, Bandwidth, Percent Cached, Cached Data) and the period control in its head: 24 Hours, 7 Days, 30 Days (`pg_cloudflare_period()`; a session that kept "All Time" or "Custom" reads 30 days).
- "Cache": the rose "Clear Cloudflare's cache" (purge everything), then the switch rows "Clear it together with Pinegrap's cache" (`cloudflare-purge-together.md`) and "Cloudflare development mode" with its line "Cloudflare serves nothing from its cache for three hours." Named so it is not taken for Pinegrap's own development mode.
- "Images": the WebP cache rule card as it was, under the title (`cloudflare-image-vary-rule.md`); shown once the image delivery columns exist.
- "Protection": switch rows "Under Attack Mode" and "Always Use HTTPS", each with one line.
- A switch row is `$switch_row()`, Design examples' "Switch rows" (`.pg-set-switch-row`): icon tile, the name as the switch's label, the line as its description, the switch submitting its own `disable_shortcut` form; the switch toggled last gets focus back after the redirect.

## How does DNS Records fold?
- One folded row (`pg_settings_fold_row()` of `includes/settings/fold.php`, key `cloudflare-dns`), its table at the card's full width (`.cf-dns` in `backend.src.css`). Open: the line counts the records, the body has the search, "Add Record" and the table; Add, Edit and Delete as `cloudflare-dns-dialog.md` says.
- Folded: the line "Folded: the records are not read from Cloudflare." and no DNS read is sent, so a token without DNS Edit gives no DNS error then.
- Kept for the person in `user.tours_seen`: `cloudflare_dns_fold.1` folded, `.0` open (`pg_cloudflare_dns_fold_key()`; writing one drops the other). Open at first (`pg_cloudflare_dns_folded()`).
- The head click is turned by backend.js's folded-row handler; the page's script then posts `dns_fold`: folding in the background (answered 204), opening a card whose records were not read through the form, which reloads the page and reads them.

## What left the page? (CK3)
- Zone Logs with Firewall Events, Audit Logs, the Brotli and Rocket Loader switches, the periods "All Time" and "Custom", with their reads and the helpers only they used (`pg_cloudflare_log_range()`, `pg_cloudflare_audit_before()`). Brotli and Rocket Loader stay as they are set at Cloudflare. Their language keys are still in the files: no tool removes a key.

Pinned by `tests/cloudflare_screen_layout_test.php`, `cloudflare_dns_records_test.php`, `cloudflare_analytics_range_test.php`.

Related: docs/memory/platform/cloudflare-keys-drawing.md, docs/memory/platform/cloudflare-connection.md, docs/memory/platform/cloudflare-tools-failed-reads.md
