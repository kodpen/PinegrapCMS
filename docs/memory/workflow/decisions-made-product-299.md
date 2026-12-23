---
name: decisions-made-product-299
description: Decisions made, product part 299 (2026-12-23, architect): the Price step setting, a photo's location, the timeline's Delivered step, a language's old addresses, a link's contact, an unshippable line
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-product-298.md`.

## Does the catalog's price filter keep its "Price step" setting? (architect, 2026-12-23)
- No. The designer's "Price step" row is removed; the two price boxes are text boxes (`inputmode="decimal"`) read by `pg_parse_amount()`, so a comma and a dot both work.
- A stored `price_filter_step` is no longer read; no upgrade step. No script for the arrow keys.

## Is a photo's location kept when it is uploaded? (architect, 2026-12-23)
- No. A photo's location data is removed when it is uploaded, at every door that writes the site's files, by one shared function: no recompression; orientation, colour profile, pixels and camera details stay. A file it cannot be removed from without loss goes through the engine's optimise. No setting.
- It holds for what is uploaded to the site's files. Workspace team files and earlier uploads are questions of their own.

## When does the order's timeline say "Delivered"? (architect, 2026-12-23)
- When every parcel of the order is delivered and no line has a quantity left to ship; the date is the last parcel's. Before, the first delivered parcel filled the step while another address still waited.
- Until then the step keeps its estimate and one line says how many of the parcels were delivered. An estimate never fills it (#3454, #3574); a cancelled order's rule (#12872) is unchanged.
- It follows the order screen's head, where an order is delivered once all of it is (`commerce/order-screen-head.md`).

## What happens to a language's old addresses? (architect, 2026-12-23)
- Settings > Languages and Translation writes short links itself; redirects are short link options, kept nowhere else (owner, 2026-10-19, `platform/short-link-redirects.md`).
- A language turned off or removed: `<prefix>` to the site's root and `<prefix>/*` to `/$1`, 302. A changed prefix: `<old>` to `/<new>/` and `<old>/*` to `/<new>/$1`, 301.
- No box; the save's notice says what it added and removed, and staff see the links on Short Links.
- Nothing chains: a prefix changed again turns its earlier links to the new one. A language turned on again, or one that takes the prefix, removes its own links, and the prefix check does not count them. A name a page, a file or a hand-made link holds is left, with a warning.
- The save knows its own links by their name and destination; no column. The API and the MCP write through the same function.

## Which other links carry the contact they were sent to? (architect, 2026-12-23)
- Follows `decisions-made-product-296.md` (the preferences link). A deleted contact and an address staff emptied also count as a contact that left the address.
- The List-Unsubscribe address carries the contact too; the one-click unsubscribe (POST) is unchanged and addresses already sent keep working.
- The address confirmation link carries the contact: when that contact is no longer on the old address nothing changes. Every link that is not valid says the same one sentence (`decisions-made-product-148.md`).
- A confirmation link sent before the change is not valid when the audit trail shows a contact left the old address since it was made.
- Unsubscribing from the card turns off the mail to the address, whoever holds it now.

## What does the checkout do with a line no shipping method serves? (architect, 2026-12-23)
- The whole cart is refused and the sentence names the product; the line is not taken out by itself. A line without a method never counts as 0 days of transit; one pure function picks the shortest time for every caller.

Related: docs/memory/designer/widget-default-parts-order.md, docs/memory/platform/language-address-prefix.md, docs/memory/platform/page-rename-redirect.md
