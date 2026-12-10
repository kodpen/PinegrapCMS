---
name: host-403-after-burst
description: The web server's own 403 page on every address after a burst of heavy requests is the host blocking the client's address, not Pinegrap's firewall; how to tell them apart (2026-12-10)
---

## What does it look like?
- Every address of the site answers the server's plain "403 Forbidden" page (on LiteSpeed it names LiteSpeed Web Server), the home page and a static CSS file too, for some minutes, and to one client address only. Other sites of the same hosting account answer the same to that address. A visitor on another network still gets the site.
- Often a `503 Service Unavailable` comes first, while the burst runs.

## How is it told from Pinegrap's own refusal?
- `waf_deny()` (`waf.php`) prints Pinegrap's own light page with a "Reference" code and writes the event to the Firewall Log (`view_waf_log.php`). The server's page has neither.
- A static file answering 403 means the request never reached PHP: no Pinegrap code decided it. The Firewall Log shows no refusal for that address or time.
- Cloudflare in front changes nothing: the page still comes from the origin (`cf-cache-status: DYNAMIC`, the origin's server header).

## Where to look on the site?
- Performance Log (`view_performance_log.php`): the requests of that minute, their time and peak memory; many long requests at once from one address are the burst.
- Firewall Log: `db-unavailable` records with MySQL error 1203 (`max_user_connections`) in that minute say the database's connection limit was reached, which is also when visitors get the "temporarily busy" answer.
- The decisive record is the host's own log (its error log, or the log of its request filter); the panel cannot read it.

## What was the case of 2026-12-10?
- Two live sites on one shared LiteSpeed host, behind Cloudflare: opening "New design" › "Template" on the Visual Page Editor home started about 21 `design_preview.php?...&still=1` requests at once, 9 to 15 s and 83 to 151 MB each. The address was blocked for some minutes; a phone on mobile data got "temporarily busy" while it ran. Issue #14762, fixed before 2026.11.0 is released (`workflow/decisions-made-product-198.md`).
- Not the cause, though first suspected: the site's own firewall, a rule for one screen, a difference between the two sites' hosting. The second site failed the same way once the same tab was opened there.

## What is the rule for a screen?
- A screen never starts an unbounded number of heavy requests at once: frames, previews and pictures drawn by PHP load a few at a time (`designer/design-live-pictures.md`).

Related: docs/memory/waf/README.md, docs/memory/designer/design-live-pictures.md
