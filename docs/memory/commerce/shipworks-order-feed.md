---
name: shipworks-order-feed
description: ShipWorks feed (getcount, getorders): which orders it sends (complete, exported, never cancelled), the exported mark's Audit trail line, no order status sent (#9138, #9142)
module: order_status
---

## Which orders does the feed send?
- `getcount` and `getorders` take orders changed after ShipWorks' `start` (`orders.last_modified_timestamp`) whose status is `complete` or `exported`: `pg_order_to_ship_sql()` (`includes/fn/order_status.php`), the same condition in both, so the count matches the download. The shipping report and sales reports take the same two statuses.
- Left out: `cancelled`, an order whose status was lost (`''`, the old single-L cancellation) and a cart (`incomplete`).
- Before #9142 both took every status but `incomplete`, so a cancelled order was counted and downloaded with its address and items as an order to ship, and sent again when the cancellation moved its stamp.

## Where is the buyer's note?
- `<Note public="true">Buyer's note: …</Note>` in `<Notes>` of each recipient's order, after the payment warning; none without a note (`order-buyer-note.md`).
- The feed's schema has no element of its own for it: `Notes` holds any number of `Note`, with `public` (default false) and `date`. "Public notes are printed on invoices, for customer comments and the like"; private ones are the staff's own. Source: "Module Development: ShipWorks Reference Guide" on support.shipworks.com, its XSD (article attachment 4407013092635).

## What does ShipWorks still not see?
- `getmodule` declares `OnlineStatus supported="false"` and no `<Order>` carries a status. An order cancelled after ShipWorks downloaded it is no longer sent, but stays in ShipWorks as it was; the warehouse learns of the cancellation only from the store. Sending each order's status needs the ShipWorks module's status capability, untried against ShipWorks.

## What does a download write?
- Once the whole feed is built, `pg_order_export_done()` moves its `complete` orders to `exported` (only while still `complete`), with the same Audit trail line as the order list's exports: `update`, status complete → exported (#9138), and one Site Log line with the number of orders and the ShipWorks user's name (#18769). The request has no panel session, so the Audit trail line's source is `job`.
- A read that fails half way marks no order and answers `<Error>` with code 7 (`export-file-whole-lists.md`). An error while marking does not stop the feed.
- `updateshipment` writes tracking numbers through the shipment write path (`shipment-write-path.md`).

## Tests
- `tests/shipworks_order_feed_test.php` (status condition, both queries, the audit line), `tests/shipworks_write_path_test.php`.
