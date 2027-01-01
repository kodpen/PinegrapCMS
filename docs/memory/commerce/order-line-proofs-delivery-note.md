---
name: order-line-proofs-delivery-note
description: A delivery note does not list goods whose proof the buyer has not approved: which doors refuse, what the step, the form, the invoice and the API say, what frees the goods
module: order_proofs
---

## May a delivery note list goods that wait for their proof?
- Architect (2026-12-28, #22715): no. The note asks the condition every shipping door asks (`pg_order_proof_line_waits_sql()`, `commerce/order-line-proofs-panel.md`). Before, a waiting line was left off only while other goods could go; where only such goods were left the note listed them.
- Units already sent are not held: after "Ship it all the same" with a shipped quantity of 1 of 2, the note lists that 1.

## What frees them?
- The approval, by the buyer or by staff for them; a shipped quantity saved with a reason under "Ship it all the same"; a refund.
- Goods not in the shop yet are kept off a note the same way: `erp/erp-waybill-goods-not-in-shop.md`.
- A counter sale and an order without a shipping address have no shipment card: only the approval or the refund.

## Where is it decided?
- `erp_waybill_units_of_orders()` marks the lines, `erp_waybill_units_state()` gives each good `free` and the address `held` (goods are left and none may go), `erp_waybill_units_refusal()` refuses a line above `free` with the code `proof_waits`. A note that names none of the goods stands for all, so it is refused while any waits.
- Where the units are not known (a counter sale, an order older than 90 days, no address) one note lists every line: one waiting line holds it, unless units of it were sent all the same (`erp_waybill_units_held()`). A counter sale's note leaves off units refunded before their hand-over (`erp_waybill_units_counter_delivery()`).
- `erp_waybill_order_address()` answers the code `proof_waits` for a held address. The writer asks it again under the order's lock, so the form, a flow, a bulk run, an assistant's card and the API are all held.

## What do the screens say?
- The documents card's step is blocked, its button off, with the names and what frees them. Of several addresses the first that can be written is next (`missing` lists the held ones last); a held one has the pill "Waiting for proof approval", and on New Delivery Note's choice it is no link and shows no line count.
- The issued invoice shows a "Delivery Note" card with the reason in place of its button.
- `POST /erp/waybills` answers 409 `proof_not_approved`, a dry run too.

## What about notes written before?
- They stay, and count as before. Goods are matched by product: a note that already holds a waiting line's units also counts against another line of the same product.

Tests: `tests/erp_waybill_units_test.php`, `tests/erp_waybill_addresses_test.php`.

Related: docs/memory/erp/erp-waybill-in-parts.md, docs/memory/erp/erp-waybill-per-address-screens.md
