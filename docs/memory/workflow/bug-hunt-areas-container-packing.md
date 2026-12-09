---
name: bug-hunt-areas-container-packing
description: Bug hunt of the checkout's container packing (includes/fn/container_packing.php, get_shipping_realtime_rate() in shipping.php): what was checked, the carrier weight limit fixed, what was left
module: container_packing
---

## What did the hunt read?
- `includes/fn/container_packing.php`, the packing part of `get_shipping_realtime_rate()` (`shipping.php`), its four callers, BoxPacker's `Packer`, `VolumePacker`, `PackedBox`, `ItemList`, `PackedBoxList`, and `tests/container_packing_test.php`.

## What was fixed?
- A packed container had no weight limit, so many items in one large container made a parcel above the carrier's limit (USPS 70 lb, UPS 150 lb). The carrier refused it and the cart got no real-time rate at all. Now BoxPacker fills a container up to that limit: `commerce/container-packing.md`.

## What was checked and read clean?
- An item with no size or weight fits every container and packs; many such items share one container.
- An item taller than every container, or one that fits only on its side, is a parcel of its own (#14024); one that fits only turned flat (length and width swapped) is packed.
- Many items over one container: BoxPacker opens more containers; 200 items pack in about 0.1 s, so a large quantity does not stall checkout.
- Decimal sizes (0.3 to 2.5 in) pack as tightly as whole ones.
- A lone "container required" item keeps its weight in the packed box: the `foreach … break` in `shipping.php` leaves BoxPacker's item heap whole.
- Inner and outer sizes: a container has one set of sizes, so there is none to disagree.
- Units: products and containers are both stored in inches and pounds, whatever the site's Units choice.

## What was left, and why?
- A zero or negative size: product and container columns are unsigned, so no negative size is stored. A container saved with all sizes 0 takes only items without sizes; the form, not the packer, decides whether such a container is allowed.
- BoxPacker's `PackedBoxList::compare()` returns a float that SplHeap truncates, so two boxes of equal item count and volume less than 1 lb apart count as equal: only which of two equal boxes is shown changes, not the rate.
