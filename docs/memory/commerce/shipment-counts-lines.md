---
name: shipment-counts-lines
description: Which order lines a reported parcel counts as sent (tracking number file, POST /orders/{id}/shipment): what a pack closed "Short" left out stays unsent, a later parcel counts the rest
module: shipping_import, order_ship_mark
---

## Which lines does a reported parcel count as sent?
- `pg_shipping_sent_items_read()` (`includes/fn/shipping_import.php`), for the tracking number file and POST /orders/{id}/shipment, under the order's ship mark lock: every line of the address as far as the shop holds it (`parcel-carries-what-is-here.md`), a gift card, a download and a bundle like any other. Before #19521 the API counted none and the file counted a short pack in full. An API call without `tracking_numbers` counts none.
- An address whose pack was closed "Short" (`order_packs.status` 2): the units in `missing` stay unsent, so the order stays in the Unshipped filter, the shipping report and the dashboard. The same product on two lines: the last line stays short. A bundle that misses a component is left out whole.
- A quantity already counted is never lowered. "Mark as shipped" and "Mark Shipped Selected" leave out the same units (`left-the-shop-counted-once.md`).

## When does a later parcel count the rest?
- With the second box since `short_at` (`pg_shipping_sent_boxes()`): numbers recorded since, those the report brings included. Labels bought before the close are one box, the pack's own; a parcel the customer was told of before the close is none.
- A pack closed short with nothing scanned has no box of its own: its first parcel counts everything.
- "Finish the pack" empties `missing` and keeps `short_at`: the first box told again still counts nothing more, the next parcel counts everything.
- What was not in the shop is counted by a number recorded after it came in.
- Once a line is counted (a recorded 0 too), a number told again, or put in the place of another, counts nothing more; a line lowered by hand stays. A bought label the API counted a short line for counts as reported from then on (`pg_shipment_label_reported()`), as the file does it for every label.

Tests: `tests/shipping_sent_items_test.php`.
