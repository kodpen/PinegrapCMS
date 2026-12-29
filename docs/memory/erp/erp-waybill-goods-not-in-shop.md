---
name: erp-waybill-goods-not-in-shop
description: Units on pre-order or back order that are not in the shop yet go on no delivery note; a partial note takes what has come, and the invoice's shipment date waits for a note
---

## May a delivery note list goods that have not come in?
- No (#23164, PR #23557). `erp_waybill_units_state()` asks what picking and packing ask, `pg_pack_line_states()` and its `waits` (`pg_pack_lines_waiting()`), so pre-order and back order are alike.
- Before, a note could be issued for a pre-order, and it wrote the invoice's shipment date as today.

## What does a mixed order get?
- A first note with what is here (3 of 5), the rest named as left off; a second one once the rest has come in.
- Nothing here: the button is disabled with "Not in the shop yet: …". The API answers 409 `goods_not_in_shop`, also for a quantity above what is here.
- An order that takes one note (a counter sale, no address) is held until all of it is in the shop, as with proofs (`commerce/order-line-proofs-delivery-note.md`).
- Notes already written stay as they are.

## When is the invoice's shipment date filled?
- Only by a delivery note really written, the first one. An invoice issued before it for an order that takes notes has none.

Tests: `tests/erp_waybill_units_test.php`, `tests/erp_waybill_addresses_test.php`.

Related: docs/memory/erp/erp-waybill-in-parts.md, docs/memory/commerce/counter-sale-preorder.md
