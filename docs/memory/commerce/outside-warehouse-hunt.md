---
name: outside-warehouse-hunt
description: Bug hunt of a shop whose parcels an outside warehouse packs (2026-12-23): Pack, packing slip, ShipWorks, tracking numbers by file and API; what was fixed and what was left
---

## Which path was followed?
- A shop stops packing by itself: the orders to pack go to a warehouse firm by screen, paper, ShipWorks and the Site API, and the tracking numbers come back one by one, by an imported file and by the API.
- Read: `pack.php`, `print_packing_slip.php`, `shipworks.php`, `includes/fn/shipping_import.php`, `includes/fn/order_ship_mark.php`, `includes/fn/pick_waves.php`, `includes/api/resources/orders.php`, `update_order.php`, `edit_orders.php`.

## What was fixed (#19105)?
- Several imports, or an import and POST /orders/{id}/shipment, at one order: the import reads the address's numbers and writes the list back whole, so numbers reported as added were lost, and the mail could go out twice. (The API's `tracking_numbers` replaces the list on purpose.) Both now hold the order's ship mark lock (`pg_order_ship_mark_lock()`) and the import reads the state under it. A busy order: the row is refused, the API answers 409 `shipment_in_progress`.
- Pack opened an address whose parcel was already sent without a word. A card above the scan box names the numbers the customer was told, or says the order was sent (`pg_order_sent_already()`). A label bought before the box is packed shows no card.
- The packing slip and the ShipWorks feed named a bundle only as itself. The slip lists "Contents" under the line, the feed adds a private note; both count the whole line (`pg_pick_bundle_contents()`). The feed's items stay as sold.
- The slip of a cancelled order printed like any other; it now opens with "This order was cancelled. Do not send this parcel."
- The ShipWorks feed sends an order whose payment is awaited; a private note now says so.
- A payment recorded as arrived did not move the order's modified time, so a client reading `modified_since` never saw the transfer arrive; `pg_order_mark_paid()` now moves it.
- GET /orders/{id} gives each line `components`: product_id, name, description, quantity for the whole line; empty when not a bundle.

## What read clean?
- Unpaid and cancelled orders never reach Pack's list or a new wave; `awaiting_payment` is in the API order.
- The same number imported twice in one file or in two files one after the other is added once and mailed once.

## What was left?
- The API's shipment does not count the lines as sent, the file import counts every line of the address as sent.
- The save on View Order does not take the ship mark lock.

## Which tests?
- `tests/order_ship_mark_test.php`, `pick_pack_bundle_test.php`, `packing_slip_address_test.php`, `shipworks_order_feed_test.php`, `api_order_shipment_answers_test.php`, `order_touch_test.php`. Five parallel imports into one order were run on a sandbox: before, 2 of 4 numbers stayed; now all 4.

Related: docs/memory/commerce/shipping-bulk-import.md, docs/memory/commerce/order-ship-mark-hunt.md, docs/memory/commerce/pick-pack-bundles.md, docs/memory/commerce/shipworks-order-feed.md
