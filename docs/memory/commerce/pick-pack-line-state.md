---
name: pick-pack-line-state
description: What packers read about a line that is not in the shop (pre-order, back order) or not paid (a trial box): the one rule, each screen, what stays as it was
module: pack_line_state
---

## Which function says what a line waits for?
- `pg_pack_line_states($ship_to_ids)` (`includes/fn/pack_line_state.php`, #21316): one row a line, a bundle one row a component: `waits` (units not in the shop), `preorder` (the day they ship, '' for a back order), `trial` (units nothing was paid for). The pick wave, the printed pick list, Pack, the packing slip and View Order all ask it. The screens load the file, `functions.php` does not.
- Pre-order: `pg_preorder_line_waits_sql()`, with the product's day of today, which may have moved since the sale. A bundle's components are read in the shape of order lines, so the same condition tells of them; a pre-order of the set itself holds all of them.
- Back order: `pg_stock_waiting_owed()` of a line whose `stock_taken` is recorded below its quantity, on a product whose stock is counted.
- An address with a checked pack waits for nothing. A cancelled order says nothing.

## When is a box "Trial, not paid yet"?
- Owner (2026-12-24, poll 443): the first box is sent as before and marked until the first charge (`workflow/decisions-made-product-329.md`).
- A recurring line with a price whose `recurring_start_date` is after the order's day. With a `subscriptions` row it stays until a `renewed` event, so a refused first charge keeps the mark; without one (a payment service that keeps the plan itself) it goes on the start date, as nobody tells the shop of the charge.
- Not on the packing slip: that paper goes to the customer.

## What does each screen show?
- Pick wave and pick list: the units to fetch now, "of 60" under them, and the reason. A line with nothing here reads 0 and is still ticked, or the wave never reads "All picked".
- Pack: "0 / 36" and "24 on back order, not in yet"; the head counts the units that are here and says to close with "Short…". The pack itself still wants all 60 (`pg_pack_state()`, `order_packs.units`), so it closes as packed only with every unit. A unit scanned beyond those that are here counts: it had come in.
- Packing slip: the quantity stays, "Not in this parcel: …" stands under the line or the component. View Order: a pill under the line's name, beside "Taken from stock".
- The API's `units` are the whole, as before; it has no field for these states.

## What was wrong before? (#20552, #20744)
- Pack asked for 0 / 60 where 36 were there, the pick list sent people for a plant not out until April, and the slip listed it as if it were in the box.

## What is left?
- With "Create a label only after the pack is checked" on, a pack closed short gets no label, also when only such units are missing (`pick-pack-label-gate.md`), and it raises the `pack_short` alert.
- Before a parcel with a part of the units counts as a checked pack (read in the code, not tried): a checked pack accepts every line of a marketplace package still "Created" (`pg_pack_marketplace_accept()`), and a cash on delivery label collects the order's whole unpaid remainder on its first label (`pg_shipment_label_collect()`).
- A line sold while its product was not counted records 0 taken and reads as a back order once counting is on (`arrived-goods-waiting-orders.md`).

Tests: `tests/pack_line_state_test.php`.

Related: docs/memory/commerce/pick-pack-pack.md, docs/memory/commerce/preorder-ship-dates.md, docs/memory/commerce/order-stock-taken.md
