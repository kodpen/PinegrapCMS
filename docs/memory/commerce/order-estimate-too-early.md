---
name: order-estimate-too-early
description: Which estimated ship and delivery day a buyer is not told: one before the day a put-off pre-order can leave, or before the day the address was sent; where it is asked, what keeps the stored dates
module: shipping, widgets_lists_order
---

## Which estimate is left out? (#24253)
- A day before the one the address's waiting goods can leave, by the day their products have now, and a delivery day before the address's ship date. `pg_shipment_estimate_too_early()` (`includes/fn/shipping.php`) decides; `pg_sw_order_addresses_wait()` says what an address waits for.
- Goods in stock beside the pre-order keep their ship day; only the delivery day goes. A later day staff type shows again. A part already sent keeps "Partially shipped" with its day.
- Symptom: "Estimated delivery 1/26/2028" beside "Pre-order, ships from 3/10/2028", and still there after "Shipped 3/6/2028".

## Who asks it?
- The order view's timeline (`pg_shipment_timeline_steps()`), its recipients' days (`pg_sw_order_recipient_days()`) and `estimated_arrival` of the storefront API.
- Not the day of a parcel's number: a parcel that follows late keeps the estimate (`tests/parcel_not_collected_test.php`).

## What keeps the dates of the sale?
- The stored `ship_date` and `delivery_date`, so the Shipping Report and `GET /orders/{id}`: #24265. The line's own note once its goods are in: #24264.

Tests: `tests/preorder_moved_estimate_test.php`.

Related: docs/memory/commerce/preorder-ship-dates.md, docs/memory/commerce/back-order-no-estimate.md
