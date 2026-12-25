---
name: decisions-made-schema-103
description: Decisions made, schema part 103 (2026-12-24, poll 477), owner: a tax zone holds any number of named taxes and an order keeps each one's amount; tables tax_zone_taxes and order_tax_parts
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-102.md`.
- Built by the plan `plans/named-tax-parts.md`.

## How many named taxes does a line carry? (owner, 2026-12-24, agent channel poll 477, message 7500)
- Asked after the hunt "a small shop in Canada, India, Australia, Switzerland" (PR #20023): a tax zone holds one rate without a name. Quebec charges GST 5 % and QST 9.975 %, India CGST and SGST; a zone at 14.975 charges the right sum, but receipt and invoice print one line and the tax report shows the second tax as 0.
- Owner (2026-12-24, poll 477): "Adlı vergi bileşenleri, sayı sınırı yok". Not chosen: "En çok iki adlı vergi" (seven columns on `tax_zones`, `order_items` and `orders`, the hunt's proposal), "Bugünkü gibi kalsın".
- Why the wider one was asked: a third tax (a cess in India, a state, county and city breakdown in the United States) would bring a two-column shape back to the same tables.

## Which tables? (architect's shape, 2026-12-24)
- `tax_zone_taxes`: `id`, `tax_zone_id` (indexed), `name` VARCHAR(50), `rate` DECIMAL(6,3) unsigned, `position`. The taxes of one zone, in the order they print.
- `order_tax_parts`: `id`, `order_id` (indexed), `order_item_id` (indexed; NULL for the order's charges such as shipping), `name` VARCHAR(50), `rate` DECIMAL(6,3), `amount` INT in minor units, `position`. What was sold, as it was named that day; a zone renamed later changes no order.
- No column is added to `tax_zones`, `order_items` or `orders`. Both tables are created in their last shape (`release/open-version-creates-last-shape.md`), in `baseline.sql` too.

## What stays as it was?
- `tax_zones.tax_rate` stays and is the sum of the zone's taxes; `order_items.tax_total`, `order_items.tax_rate` and `orders.tax` stay the sums. Every reader of a total reads as before.
- A zone with no row in `tax_zone_taxes` is one tax without a name, as today: no data is moved, a running site changes nothing at the update, an old order prints its one line.

## How is a line's tax split? (architect, 2026-12-24)
- The line's tax is counted at the summed rate, as today, and spread over the names by `pg_tax_spread()` with the rates as weights: the parts always add up to the line's total, and a price with the taxes inside splits the same way (`plans/shop-prices-with-tax-rules.md`).
- Every tax counts on the net. No tax on tax: the architect knows no place sold to today that asks for it (Quebec ended it in 2013); it is not built and not a column.
- A product with a rate of its own takes the zone's names, its rate split in the zone's proportions: zone CGST 9 + SGST 9, product at 12, gives 6 + 6. A rate of 0 gives every name 0.
- The charges `pg_order_charges_taxed()` covers are split the same way, on rows with no order line.

Related: docs/memory/workflow/decisions-made-schema-102.md, docs/memory/release/open-version-creates-last-shape.md, docs/memory/plans/shop-prices-with-tax-rules.md
