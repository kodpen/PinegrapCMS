---
name: pick-pack-parcels
description: An address that leaves in several parcels has a pack row, a label and a count for each: when a pack with units missing is checked, when the next starts, what each label declares and marks as sent
module: pack_parcels
---

## How many packs does an address have?
- One `order_packs` row a parcel: 36 of 60 are in the shop, they are one; the 24 that come in later are the next. Rules: `includes/fn/pack_parcels.php`, loaded where needed (#21607).
- `parcel_no` is a name: nothing sorts money or stock by it, and gaps are right. `location_id` is the wave's stock location, 0 the order's own; shown and filtered nowhere. A pack is one parcel from one place: no code may rest on one origin an address.
- Before: one row an address, so the 24 could not be packed, and the 36 read Short and got no label.

## When is a pack with units missing checked?
- Only units not in the shop are missing (`pg_pack_only_waits()`, `pick-pack-line-state.md`), and the box is not empty. Status packed, `units` its own count, `missing` those left for a further parcel; a pack that holds the whole rest has `missing` NULL.
- It never closes by itself: Pack offers "Close the pack" in place of "Short…", as units can be there that the stock does not know of. A scan beyond them counts.
- A unit in the shop that was not scanned: Short, with alert and without label (`pick-pack-short.md`).
- Not for a marketplace's order, cash on delivery or a counter sale (`pg_pack_parts_allowed()`): `pick-pack-label-gate.md`.

## When is the address packed again?
- Once a unit of the rest is in: waves, Pack's list, its code. The wave of the packed parcel holds it no longer and keeps its own units (`pg_pack_of_wave_sql()`).
- The next pack wants what is in no other box (`pg_pack_items_without()`). Units that left before the first pack stand in `scan_lines` as `apart`.

## Which parcel is a label for?
- `shipment_labels.pack_id`: the first packed pack without an active label, else the one being packed. An active label refuses only its own parcel. 0 stays valid: no packs, a marketplace's label, a return's.
- It declares what its pack counted, also when the rest came in between. A set counts once all of its components are in boxes: the parcel before declares the whole lines only.
- Create Labels and the automatic label skip an address with a label or a number: the next parcel's label is made by Pack as it closes, or by Create Label once its first unit is scanned.

## What is marked as sent when it leaves?
- What its pack counted (`pg_units_left_packed()`), in whatever order the parcels leave. A label's number is its pack's; any other number is the first packed one's that did not leave.
- "Mark as shipped", the number file, the API and ShipWorks count the next packed parcel, then the one after.
- Parts of a set in a box that left before the set is whole: the set is not sent, the parts are gone (`pg_pack_orders_loose()`, #23256). A cancel or a deletion puts them back only with the sent units, and a stock count no longer expects them on the shelf. Before, cancelling the rest gave the stock pieces the buyer had.
- A box that holds only parts of a set is not waited for: the box that makes the set whole goes first, and a set whose late part came in is marked whole, packed or not (`pg_pack_parcels_next()`, `pg_units_parcel_box_short()`, #24156). Before, a pickup in two boxes was never offered "Mark as shipped" and read "1 units are not in the shop yet".
- A closed parcel of a pickup closes the customer's own cancel: [[customer-cancel-parcel-closed]].
- A quantity a person typed stays, unless it is just what the packs before hold.

Tests: `tests/pack_parcels_test.php`. Walked on a sandbox: 36, 24, then 2 more.

Related: docs/memory/commerce/pick-pack-pack.md, docs/memory/commerce/second-parcel-counts-the-rest.md, docs/memory/commerce/units-to-send.md
