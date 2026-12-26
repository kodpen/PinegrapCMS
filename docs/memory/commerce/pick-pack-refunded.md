---
name: pick-pack-refunded
description: Units refunded before sending, in pick waves, Pack, the packing slip, labels and shipment marks: not picked, not packed, not counted as sent; an address packed already is marked
module: pack_units
---

## What happens to a line refunded before it was sent?
- Architect (2026-12-24): it is not picked, not packed and not counted as sent. A line refunded whole is not on the pick list, on Pack or on the packing slip; one refunded in part counts for what is left.
- The units come from `pg_orders_units_to_send()` (`units-to-send.md`); `includes/fn/pack_units.php` only turns its answer into what a screen shows. A line whose `known` is false keeps its ordered quantity everywhere, as before.
- An open wave shows the change when it is opened again, with the reason on the row: "2 refunded before sending".

## What does Pack ask for?
- The units still to send. An address that is all sent (a tracking number typed before the box was packed) still opens and asks for its lines less what was refunded.
- A pack closed short and sent stays at what is missing: its other units left.
- A bundle is read by its order line: each unit of it given back takes its members along.

## What if the address was packed before the refund?
- Nothing is unpacked by itself. Pack, the wave's addresses and the order screen's card say "2 refunded before sending: take them out of the box".
- Create Label and "Mark as shipped" ask once before they go on. A run nobody watches (the automatic label, Create Labels, "Mark Shipped Selected") passes the address over and names the reason.

## What does a shipment write?
- A mark, the tracking number file, `POST /orders/{id}/shipment` and ShipWorks write the ordered quantity less what was refunded before sending as `shipped_quantity`, and leave out what a pack closed short left out (`left-the-shop-counted-once.md`).

Tests: `tests/pack_units_test.php`.

Related: docs/memory/commerce/units-to-send.md, docs/memory/commerce/pick-pack-waves.md, docs/memory/commerce/pick-pack-pack.md, docs/memory/commerce/order-mark-shipped.md
