---
name: container-packing
description: How checkout packs cart items into shipping containers for a real-time rate (shipping.php, includes/fn/container_packing.php): which items go in, the BoxPacker box and item
module: container_packing
---

## Where are containers used?
- Only in `get_shipping_realtime_rate()` (`shipping.php`), for a UPS/USPS real-time rate: every enabled container, largest first, when the cart has more than one item without free shipping or one item with "container required". No product, shipping method or other table stores a container's id, so deleting a container leaves nothing behind.
- A carrier label service's quote (`pg_shipping_label_rate()`) does not pack.

## Which items go into a container?
- `pg_container_item_fits($item, $container, $max_weight)`: kept flat, the item's height within the container's height, length and width either way round, and the container's weight plus the item's within the carrier's limit. An item that fits no container is a parcel of its own.
- BoxPacker is told to keep items flat (its "3D rotation" packed two 24 x 12 x 18 items into a 28 x 18 x 24 box). Until #14024 the check turned items every way: a tall item that fitted only on its side was handed over, BoxPacker threw "too large to fit into any box" and the whole cart got no real-time rate.

## What box and item does BoxPacker get?
- `pg_container_packer_box($key, $container, $items, $max_weight)`: inner and outer sizes alike, the height as depth, the container's weight as empty weight and a maximum of that plus every item (a fixed 9999999 lb sat below a container weight the form takes, #14024), lowered to the carrier's limit. `pg_container_packer_item($key, $item)`: kept flat. Sizes in inches, weights in pounds, as stored.

## What weight limit does a packed container keep?
- The carrier's parcel limit, `pg_container_carrier_max_weight($service)`: USPS 70 lb, UPS 150 lb, none for another service. BoxPacker fills a container up to it and opens another for the rest.
- Why: until the container-packing bug hunt, ten 20 lb items that fitted one large container made a 201 lb parcel; USPS and UPS refused it and the whole cart got no real-time rate ("Sorry, that shipping method is not currently available"), although each item alone had one.
- An item too heavy for the limit inside any container is a parcel of its own (the carrier may still refuse it, as before).
- A box BoxPacker packed with one item that needs no container is shipped without it. A packed box's weight is the container's plus its items'; its sizes are the container's.

Related: docs/memory/ui/container-shared-form.md, docs/memory/ui/container-form-units.md
