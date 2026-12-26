---
name: pick-pack-parcels
description: An address that leaves in two parcels has a pack row, a label and a count for each: which pack is current, when the next one starts, what each parcel's label declares
---

## How many packs does an address have?
- One `order_packs` row for each parcel that leaves: 36 of 60 are in the shop, they are parcel 1; the 24 that come in later are parcel 2.
- `parcel_no` is a name, not an order of sending and not a count: nothing sorts money or stock by it.

Related: docs/memory/commerce/pick-pack-pack.md, docs/memory/commerce/units-to-send.md
