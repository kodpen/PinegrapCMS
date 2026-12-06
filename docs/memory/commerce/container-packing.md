---
name: container-packing
description: How checkout packs cart items into shipping containers for a real-time rate (shipping.php, includes/fn/container_packing.php): which items go in, the BoxPacker box and item
module: container_packing
---

## Where are containers used?
- Only in `get_shipping_realtime_rate()` (`shipping.php`), for a UPS/USPS real-time rate: every enabled container, largest first, when the cart has more than one item without free shipping or one item with "container required". No product, shipping method or other table stores a container's id, so deleting a container leaves nothing behind.
- A carrier label service's quote (`pg_shipping_label_rate()`) does not pack.

## Which items go into a container?
- `pg_container_item_fits($item, $container)`: kept flat, the item's height within the container's height, length and width either way round. An item that fits no container is a parcel of its own.
- BoxPacker is told to keep items flat (its "3D rotation" packed two 24 x 12 x 18 items into a 28 x 18 x 24 box). Until #14024 the check turned items every way: a tall item that fitted only on its side was handed over, BoxPacker threw "too large to fit into any box" and the whole cart got no real-time rate.

## What box and item does BoxPacker get?
- `pg_container_packer_box($key, $container, $items)`: inner and outer sizes alike, the height as depth, the container's weight as empty weight and a maximum of that plus every item, so weight never stops packing (a fixed 9999999 lb sat below a container weight the form takes, #14024). `pg_container_packer_item($key, $item)`: kept flat. Sizes in inches, weights in pounds, as stored.
- A box BoxPacker packed with one item that needs no container is shipped without it. A packed box's weight is the container's plus its items'; its sizes are the container's.

Related: docs/memory/ui/container-shared-form.md, docs/memory/ui/container-form-units.md
