---
name: erp-waybill-in-parts
description: An address whose goods go in parts takes a delivery note for each part: what the next one lists, its limit, cancels, refunds, "Part 1 of the order", the API
module: units_to_send
---

## Which units does the next note of an address list?
- Architect (2026-12-25, #20475): the units on none of the address's open notes, less those refunded before they were sent. Once some have left and others have not, those that left; where these are all noted, or nothing is recorded as sent, all that are left.
- A line whose proof the buyer has not approved (`commerce/order-line-proofs-model.md`) stays off the note while other goods can go, and the form and View Order name it (PR #22702; before, the note of the ready goods listed it too). Where only such goods are left they are listed: who writes the note decides.
- The figures come from `pg_orders_units_to_send()` (`commerce/units-to-send.md`); `erp_waybill_units_state()` (`includes/erp/waybill_units.php`) sets the notes' lines against them. No column ties a note's line to an order line: they are matched by product, or by description where one of the two has no product.
- Before, a note listed every unit of the address and one open note stood in the way of a second: 8 of 10 boxes sent today were a paper that said 10, and the other 2 had none.

## What may a note not pass?
- The open notes of an address never list more than was ordered less what was refunded before it was sent. A quantity above it, or a product the address did not order, is refused with the figures (`erp_waybill_units_refusal()`, asked under the order's lock). More goods than ordered are an order sent again (`commerce/order-follow.md`).
- A line without a product that names none of the goods (a pallet) is let through.
- A line in weight or measure (KGM, LTR: `erp_waybill_measure_units()`) cannot be counted against pieces: it holds all that is left of its product. A note that names none of the order's goods holds all of them. Any other unit (box, set) is counted as it is written.

## What gives units back?
- A cancelled note does. A return of delivered goods does not.
- A unit refunded after its note stays on that note, and nothing is then missing.

## Which orders take one note, as before?
- A counter sale, an order without a shipping address, a note written for the whole order (`ship_to_id` 0), and an address with a line whose units are not known (older than 90 days, nothing recorded).
- An address whose goods were all refunded before they were sent takes none: `no_goods`.

## What does a note do once for its own units, and what not at all?
- It moves no stock. The e-Delivery Note is sent a note at a time, once each. The order's Shipped state is not read from notes; the recipient's ship date and the invoice's date and carrier are filled by the first note only, where empty.
- A later part's ship date starts as today, unless the order recorded a day after the earlier notes'. `erp_waybill_ship_date_line()` compares only the first part with the order's date.

## What do the papers say?
- "Part 1 of the order" (`waybill.part`; "… for this address" where the order has several) only while the address has a second open note, never of how many. Writing the second, or cancelling one, draws the kept PDF of the others again (`erp_archive_replace_waybill()`).
- The order's invoice names its notes in the order they were issued (`invoice.waybills`). A template the shop saved prints neither until it adds the placeholder.

## What does the API answer?
- `POST /erp/waybills`: the same lines and limits. 422 on `lines` with the figures; 409 `order_already_shipped` (`invoice_already_shipped` with `invoice_id`) names the notes that hold the units.

Tests: `tests/erp_waybill_units_test.php`.

Related: docs/memory/erp/erp-waybill-per-address.md, docs/memory/erp/erp-waybill-per-address-screens.md, docs/memory/commerce/order-sent-in-parts.md
