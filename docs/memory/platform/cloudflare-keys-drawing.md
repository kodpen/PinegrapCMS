---
name: cloudflare-keys-drawing
description: The drawing of the Unsplash and Cloudflare rows on Connections and of the narrowed Cloudflare Tools page (plan config-keys-to-settings, CK1 to CK4): one sheet of eight boards; what it settles
---

## Where is the drawing?
- `platform/cloudflare-keys-drawing/`: `keys-cloudflare.html` with `keys-dark.jpg`, `keys-light.jpg` (boards A to F) and `tools-dark.jpg`, `tools-light.jpg` (G, H). The dark pictures are in Turkish, as the owner saw them.
- `?theme=dark` gives the dark look, `?f=B` one board (`?f=ABC` several), `?lang=tr` Turkish labels, `?notes=0` the boards without their lists.
- Owner (2026-12-06): "Çizildiği gibi" to A to F (agent channel poll 67, message 930); to G and H his own words, which kept DNS Records (poll 68, message 931). The sheet was corrected to them (`workflow/decisions-made-product-183.md`).

## How does a worker read it?
- Under each board a list of number, part, today, new; a red pin names the line. A step builds every line of its boards and ticks each number in its PR's "Screen check".
- Where the sheet and `plans/config-keys-to-settings-steps.md` differ the sheet wins. Zone names, figures, dates and the key are examples.

## Which board belongs to which step?
- A, "Unsplash" not connected, the row and its page: CK1. B, the same connected, with "Disconnect" and "Where it is used": CK1.
- C, "Cloudflare" not connected, the token box and "Check the token": CK2. D, the form after the check, with the select "Zone": CK2. E, connected: CK2. F, the row on a demo or hosted site: CK2.
- G, Cloudflare Tools in one column of five cards, and the "DNS Records" card folded: CK3; pin 3, the switch "Clear it together with Pinegrap's cache": CK4.
- H, what leaves the page: CK3.

## What does the sheet settle that the words left open?
- A row's page has Figma's three cards. The form's button row is "Save" alone; "Disconnect" (rose) stands in "Status". Cloudflare's "Where it is used" carries "Open Cloudflare Tools".
- A connected Cloudflare row's "Status" shows the zone's name and the day the token was saved; the token box is empty with "Leave empty to keep the saved token".
- On a demo or hosted site the Cloudflare row has no state pill and no button, one muted line.
- The token's help line names six permissions: Zone Read, Cache Purge, Zone Settings Edit, Cache Rules Edit, Analytics Read, DNS Edit.
- "DNS Records" is drawn with the fold row of Design examples' "Settings pane" (`pg_settings_fold()`), as a card of its own with the table at the card's full width. Open, its head shows the count of records; folded, the line "Folded: the records are not read from Cloudflare.".
- "Traffic" keeps the segmented period control with three choices. "Clear Cloudflare's cache" stays a rose button at the top of "Cache".
- "Write the cache rule" shows only while the rule is missing or changed, as today; the sheet draws it for its place.

Related: docs/memory/plans/config-keys-to-settings.md, docs/memory/plans/config-keys-to-settings-steps.md, docs/memory/workflow/decisions-made-product-183.md, docs/memory/platform/cloudflare-dns-dialog.md
