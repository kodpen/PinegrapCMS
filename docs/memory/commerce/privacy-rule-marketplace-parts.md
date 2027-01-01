---
name: privacy-rule-marketplace-parts
description: Amazon and TikTok Shop retention rules with an order sent in parts: it waits while goods are to be sent, the days count from the last parcel; a rest cancelled there counts as sent
module: privacy_still_running, privacy_retention
---

## When is the buyer of an order sent in parts anonymised?
- Architect (2027-01-01): it waits while there are goods to send, and the term (30 days at most) counts from the delivery of the last parcel; a cancelled rest counts as sent (#24282). Before, it counted from the first parcels and the address was gone before the rest left.

## What are goods to send?
- `pg_privacy_marketplace_rest()`, the shop's own measure (`pg_orders_units_to_send()`), skip `to_send`, with two differences:
  - units cancelled on the marketplace after a part had left are only written on the import's line (`warned`, `unmatched` in `marketplace_order_map.lines_json`) and are taken off the rest;
  - an order whose units nobody counted, with a ship date, was shipped on the marketplace: the import writes that date only then.
- A rest finished in Seller Central while the shop's order still says 1 of 3 goes on waiting: set the shipped quantity on View Order. The card counts it under "Goods or access still to come".

## Which day counts?
- The last delivery; a parcel sent after it and not delivered yet counts from its own ship day, so no lost delivery note keeps the data for good. Otherwise as `amazon-privacy-rule.md`.
- Each TikTok package is an order of its own here and counts by itself.

Tests: `tests/privacy_still_running_test.php`, `tests/privacy_retention_test.php`.

Related: docs/memory/commerce/amazon-privacy-rule.md, docs/memory/commerce/tiktok-shop-privacy-rule.md
