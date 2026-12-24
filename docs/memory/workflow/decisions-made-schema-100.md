---
name: decisions-made-schema-100
description: Decisions made, schema part 100 (2026-12-24), owner: prices stated with their tax; orders.prices_include_tax is built, the setting is a config_text row, no config column
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The product decision: `decisions-made-product-332.md`.

## May the open version add the two columns of prices with tax? (owner, 2026-12-24, agent channel poll 414)
- Owner (2026-12-24): "İki sütun eklensin".
- Approved: `config.ecommerce_prices_include_tax` and `orders.prices_include_tax`, both TINYINT(3) UNSIGNED NOT NULL DEFAULT 0. 0 is today's rule: the tax is added to the price.
- Built: `orders.prices_include_tax` alone, by step PT1 of `plans/shop-prices-with-tax.md`, in the open version's migration file with the idempotent helpers and in `baseline.sql`. Nothing is filled: every placed order reads 0.
- Architect (2026-12-24): the `config` column is not built. `config` takes no new column (`data/config-table-no-varchar.md`) and no query filters on this setting, so it is the `config_text` row `ecommerce_prices_include_tax`: '1' is on, no row is today's rule. One function reads it; no step reads the row itself.

## Why does an order keep the rule beside the setting?
- Architect: an order's lines mean something else under each rule (the tax inside the line, or on top of it). A setting changed later must not change how a placed order, its invoice or its refund reads.
- So every reader of an order follows `orders.prices_include_tax`, and the setting is read only where a cart is priced.

Related: docs/memory/workflow/decisions-made-product-332.md, docs/memory/plans/shop-prices-with-tax-rules.md
