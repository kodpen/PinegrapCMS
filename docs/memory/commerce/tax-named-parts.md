---
name: tax-named-parts
description: The named taxes of a tax zone (GST + QST, CGST + SGST) and the amount of each on an order: the two tables, the one module that reads and writes them, how a tax and a refund are split
module: tax_parts
---

## Where are a zone's named taxes and an order's share of each kept?
- `tax_zone_taxes` (a zone's taxes, in print order) and `order_tax_parts` (what an order was charged under each name; `order_item_id` NULL is the order's charges), both created by `upgrade_2026_11_0_named_taxes()`. Columns and why: `workflow/decisions-made-schema-103.md`.
- Only `includes/fn/tax_parts.php` reads and writes the two; its head lists the functions. A door calls it and holds no SQL of its own.
- No row is one tax without a name, and so is a site whose update has not run: the reads answer an empty list, the writes `true` without a query.

## Who keeps the sums?
- `tax_zones.tax_rate`, `order_items.tax_total` and `orders.tax` stay the sums; the module changes none of them. `pg_store_tax_zone_save()` writes the sum of a zone's taxes into `tax_rate` (`tax-named-parts-zone.md`).
- No door changes the `tax_rate` of a zone with names alone (the zone list and the API refuse it). Where the two differ all the same, a split still adds up: the names' rates are read as proportions of the rate the line was taxed at.

## How is a tax split over the names?
- `pg_tax_parts_split($tax, pg_zone_taxes($zone), $rate, $step)`: the tax is counted first at the summed rate, then spread by `pg_tax_spread()`. `$rate` is the rate the line was taxed at (a product's own too), `$step` is `pg_currency_minor_step()`: 100 in yen, 1 in dinars, whose amounts are kept in hundredths.
- A unit that does not divide goes to the first of equal names. A tax below zero is split as the same tax above it, so the unit comes back from the name it was put on; `pg_tax_spread()` alone would take it from the last one.
- A zone whose names are all at 0 with a product that has a rate of its own: the first name carries it, so the parts still add up.

## How does a refund or a return take its share?
- `pg_tax_parts_share($parts, $tax, $step, $earlier)`, with the parts of the line as sold. `$earlier` holds the taxes given back before, oldest first: each piece is shared over what the names still hold. Shared over the whole each time, three refunds of one cent would all come from the first name.
- The same call gives what is left of a line's parts after the order's discount.

## When do the rows go?
- With the order (`delete_order.php`, `pg_local_order_discard()`) and with the zone (`pg_store_tax_zone_delete()`; orders keep the names they were sold under).
- A line that leaves an order whose parts are written needs `pg_order_tax_parts_save($order_id, $order_item_id, array())`. The places that delete one line (`remove_order_item()`, `pg_order_drop_saved_lines()`, `pg_cart_held_remove()`, `remove_item_from_cart.php`, the counter sale, a marketplace order's dropped line) do not call it yet: the step that writes the parts (NT3) decides by when it writes them.
- The privacy tool does not list the tables: they hold a tax's name and an amount, nothing of a person.

Related: docs/memory/commerce/tax-named-parts-zone.md, docs/memory/workflow/decisions-made-schema-103.md, docs/memory/commerce/prices-with-tax-rule.md, docs/memory/commerce/tax-automatic-rules.md
