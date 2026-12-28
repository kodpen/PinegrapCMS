---
name: pick-pack-bundles
description: A bundle line picked and packed as its components: units multiplied, a product also sold alone summed, old orders unchanged (#15115)
module: pick_pack
---

## How is a bundle line picked and packed?
- A bundle order line that has `order_item_components` rows is shown as its components on the Picking list (`pick_wave.php`, `print_pick_list.php`, GET /pick-waves/{id}) and on Pack (`pack.php`): one pick line and one pack line per component, units = component quantity × bundle line units.
- One pure function does it for both: `pg_pick_pack_expand_bundles()` (`includes/fn/pick_pack.php`); the rows come from `pg_pick_pack_bundle_components()` (`includes/fn/pick_waves.php`), read in `pg_pick_wave_lines()` and `pg_pack_items()`.
- Each component brings its own shelf address, code, barcode, picture and options; the bundle itself has no shelf (`pick-pack-shelf-address.md`).

## What of a service inside a set (a machine with its installation)?
- A component that is not shipped (`products.shippable` 0) and has no counted stock (`inventory` 0) is no goods; a part made while shipping was off keeps 0 there, so its counted stock keeps it on the papers: `pg_pick_pack_goods()` leaves it out of the Picking list, Pack, the packing slip and the parcels, and `pg_pick_units_sql()` and `pg_pack_line_states_sql()` count the same. A set of services alone is picked as itself; a product deleted since the sale stays.
- Before (#22670) the Picking list sent staff to "No shelf" for the installation and Pack stayed at 1 of 2 units: the pack could only be closed short, so its address stayed open.
- View Order, the API and ShipWorks still name everything the set was sold with.

## What when the same product is in a bundle and sold alone?
- It is one line: `pg_pick_list_totals()` sums per product and location, `pg_pack_lines_build()` per product. Every scanned unit counts toward that sum.

## How are an address's units counted?
- The same way: `pg_pick_units_sql()` counts a bundle line as its components' quantities times its units, in the waiting addresses (single-item rule, the Make a wave drawer's units, Pack's address list), the waves list, a wave's Addresses view and GET /pick-waves (#16480).

## What about an old order?
- A bundle line with no component rows (sold before bundles kept them) stays as today: the bundle line is shown as itself.
- Order records are not changed. No table, column, setting or migration.

## What does a component deleted since the sale read?
- "A removed product", with its units (`pg_pick_line_names()`, #19827): the component row keeps no name. Pack can then only be closed short.

## What does the short pick's held count read?
- `pg_pack_held_rows()` reads the same way, by the stock count's read, unpaid orders and those without an address too: an `order_items` line with component rows holds nothing itself; its components' `stock_taken` hold the units, less those of the sets that left (`pick-pack-short-count.md`).

## Why?
- Before, both read `order_items` only: the Picking list showed the bundle with "No shelf", and on Pack scanning the products inside answered "This product is not on this order"; the pack could only be closed short. Architect (2026-12-12): pick and pack as components, a product sold alone too summed into one line. PR #15230.

## What pins it?
- `tests/pick_pack_bundle_test.php`. The queries were not run on a database.

Related: docs/memory/commerce/product-bundles.md, docs/memory/commerce/pick-pack-pack.md, docs/memory/commerce/pick-pack-waves.md
