---
name: store-viewed-together-order
description: Roadmap, not given out: products viewed together come first for who looks again, gently and without personal data; the proposed shape and what it needs from today's design
---

## What is this file?
- Owner (2026-12-31, `workflow/decisions-made-product-493.md`): product groups come out in a fixed order today; by statistics, what visitors look at together should come up first for who looks again, "ama agresif değil", and without sharing personal data. He meant the order on the site, not e-mail.
- For a later version: it has no steps and is not given out (`workflow/after-launch-roadmap.md`). The shape is the architect's proposal (2026-12-31).

## What is there today?
- The part "Frequently bought together" of a product page (`designer/widget-default-parts-cross-sell.md`). No list of what was viewed together and none of what a visitor saw last.
- A visit of a visitor who said yes to marketing keeps each catalogue page with its item's type and id, at most 50 pages (`visitors/lead-journey-store.md`).
- A shop page is kept by the page cache, the same for every visitor; one visitor's parts are filled in by the browser (`platform/page-cache-forms-visitor.md`).

## What is the proposed shape?
- For everybody: the site counts which products were opened in one visit and keeps pairs of products with a count, no visitor. The order inside a group and a list on the product page shift by it.
- For who comes back: what they opened stays in their own browser, which lifts what is viewed together with it. Only after a yes to the notice; the others see the first layer.
- Code orders, and no model is called for a visitor. The Site keeper looks after it as a duty: it reads pairs and counts, measures a group before and after, switches the order off where it did worse and reports. It reads no visitor.
- Gentle, as rules: the owner's own order is the base and only a few first places move; nothing is hidden; a pinned product stays; the order renews at most once a day; a pair counts only from enough different visitors; no pop-up and no "you looked at this".

## What does it need from today's design?
- The visit's page entry keeps the item's type and id: no step trims them from `lead_visits.pages`.
- Pairs come as a table of their own, added by its step, a schema question for the owner then. No table of today changes.
- The list is one more source of a product list beside `product.related` (`designer/widget-lists-product.md`), so no widget is rewritten.
- A visitor's part is drawn by the browser, as the wishlist's hearts are: the kept page stays one for everybody.

Related: docs/memory/plans/site-keeper-later-shape.md, docs/memory/visitors/lead-score.md
