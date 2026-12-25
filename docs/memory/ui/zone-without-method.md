---
name: zone-without-method
description: A shipping zone no enabled shipping method serves is said by name: the "No method" pill, the zone form, the warning when a method leaves a zone, the greeting, the set-up step
---

## How is a shop told that a shipping zone has no shipping method?
- Checkout refuses every address of such a zone, as it does a product without a zone, so the shop is told by zone name: the cure is one method, not many products.
- `No method` pill on the zone's row in All Shipping Zones, one line with a link to All Shipping Methods on Create Zone and Edit Zone, one sentence naming the zones a shipping method leaves without one (switched off, deleted, a zone taken out), and a line in the dashboard's greeting and the set-up step "Taxes and shipping".

## Which method serves a zone?
- One that is enabled and whose end time has not passed. A start time ahead, business addresses only or some weekdays alone still serve it: the shop has set the zone up, and the checkout opens it by itself.

Related: docs/memory/ui/no-zone-said-early.md, docs/memory/ui/product-list-no-zone.md
