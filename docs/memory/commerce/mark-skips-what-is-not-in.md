---
name: mark-skips-what-is-not-in
description: An address that sold only pre-orders not out yet is not marked shipped: no button, no write, no e-mail on View Order, All Orders and the Workspace; what a carrier's number still does there
module: shipping_import, order_ship_mark
---

## What was wrong?
- An address of which nothing could have left, all its lines pre-orders not out yet, was marked once: 0 shipped was written, today became its ship date, and the customer got the "Order Shipped" e-mail. A flow on `order.shipped` could hear it, and the invoice on shipment was asked for; no text message.

## What happens now?
- `pg_shipping_mark_waits()` holds for a line of which nothing more is in the shop, counted or not, so nothing is left to mark (`pg_shipping_bulk_mark_left()`). Nothing is written and nobody is told.
- View Order draws no "Mark as shipped"; the sentence of the waiting units stands in its place, also beside a line sent in part (`pg_order_ship_mark_not_in()`). A press from a screen opened earlier is refused with that sentence.
- "Mark Shipped Selected" names the order under "wait for goods that are not in the shop yet and were skipped". Of two addresses the one that can go is marked, and the notice counts the waiting units of both.
- The Workspace's ship action is refused with the units that wait. With a tracking number, and nothing counted before, it goes on (`ws_order_ship_takes()`).

## Which addresses are still marked?
- One with a line that can go: the waiting line gets 0. A back order with stock at 0, or a pre-order whose day came, goes whole.

## What does a carrier's number do there?
- It is recorded, with 0 shipped, wherever it is told. The customer hears of a shipment (tried on a sandbox, 2026-12-26):
- Import Tracking Numbers with the e-mail switch on, the API with `notify`, the Workspace: e-mail, text message, `order.shipped`. With the switch off, or without `notify`: only `order.shipped`.
- Of these the invoice on shipment is issued too, where the shop has it on, mailed or not.
- ShipWorks: only `order.shipped`; it never mails and invoices nothing.
- The file's result, the API's `waiting_lines` and the Workspace card name the waiting units.

Tests: `tests/shipped_doors_held_test.php`, `tests/units_left_test.php`, `tests/workspace_change_order_ship_test.php`.

Related: docs/memory/commerce/parcel-carries-what-is-here.md, docs/memory/commerce/order-mark-shipped.md, docs/memory/commerce/shipping-bulk-import.md
