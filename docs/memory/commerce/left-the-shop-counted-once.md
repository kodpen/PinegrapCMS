---
name: left-the-shop-counted-once
description: What a pack closed short left out, or a refund made before the parcel left, is not counted as sent: Mark as shipped for the box and again for the rest; a tracking number typed alone
module: shipping_import, units_to_send, order_ship_mark, order_list
---

## What does "Mark as shipped" count of a pack closed short?
- What is in the box: the units ordered, less those refunded before sending, less those the pack left out and those not in the shop yet (`pg_shipping_mark_items()`, `parcel-carries-what-is-here.md`). "Mark Shipped Selected" does the same. Both counted the missing pieces as sent before #20790 (#20741).
- Once every line counts its box, the next mark counts the rest (`pg_shipping_mark_rest()`). A pack closed with nothing scanned has no box: its first mark counts everything.

## Why is a second press sometimes refused?
- The rest is counted only by somebody who saw the box counted; otherwise two people marking one box would count pieces still in the shop and mail the customer twice.
- View Order compares the shipped quantities it was opened with (`pg_order_ship_mark_seen()`): "This shipment can no longer be marked shipped."
- The orders list posts when it was read (`list_read_at`) against `orders.last_modified_timestamp`: "order(s) were changed after this list was opened and were skipped". Times are whole seconds, so a list read in the very second of the first mark is taken as having seen it.
- The Workspace change refuses the rest: a card may be applied long after it was proposed.

## What does ShipWorks count?
- With a tracking number, what the tracking number file and the API count (`pg_shipping_sent_items_read()`), under the ship mark lock. Without one, the box alone, never the rest, and a line with a shipped quantity keeps it: a second report cannot be told from the first repeated. A busy lock answers error 8.

## Units refunded after the pack was closed short?
- They were among the missing. `pg_shipping_sent_pack()` takes refunds noted after `short_at` off what the pack misses (`pg_shipping_missing_after()`); before, a box not counted yet read as still missing them. The text "Missing" on Pack and the packing slip is not changed.

## What does a tracking number typed alone count of a refunded line?
- A unit refunded before the parcel left stayed in the shop; one refunded after it had been sent (#20747). When a parcel left: `created_at`, or `shipped_at` when earlier (`pg_shipment_left_time_sql()`), as a corrected number is a new row that keeps the first one's day. The address's first parcel counts.
- A parcel with no time, or a refund that names no lines, leaves the whole line sent, as before.
- A return recorded without money names a unit that had been sent, so it is taken off the units refunded before.
- The same rule in SQL is `pg_order_line_stayed_units_sql()`, for the Shipping Report and the orders with no ship date; a test compares the two over every mix.
- `order_refunds.created_at` is a DATETIME read with today's offset: across a clock change it can be an hour off.

Tests: `tests/shipping_sent_items_test.php`, `tests/units_to_send_test.php`, `tests/order_list_quick_test.php`.

Related: docs/memory/commerce/units-to-send.md, docs/memory/commerce/order-mark-shipped.md, docs/memory/commerce/shipment-counts-lines.md
