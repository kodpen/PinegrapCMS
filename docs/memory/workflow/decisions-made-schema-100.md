---
name: decisions-made-schema-100
description: Decisions made, schema part 100 (2026-12-24), owner: two columns for prices stated with their tax, config.ecommerce_prices_include_tax and orders.prices_include_tax
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The product decision: `decisions-made-product-331.md`.

## May the open version add the two columns of prices with tax? (owner, 2026-12-24, agent channel poll 414)
- Owner (2026-12-24): "İki sütun eklensin".
- Approved: `config.ecommerce_prices_include_tax` and `orders.prices_include_tax`, both TINYINT(3) UNSIGNED NOT NULL DEFAULT 0. 0 is today's rule: the tax is added to the price.
- Nothing is filled: every running site and every placed order reads 0.
- Built by step PT1 of `plans/shop-prices-with-tax.md`, in the open version's migration file with the idempotent helpers and in `baseline.sql`.

## Why does an order keep the rule beside the setting?
- Architect: an order's lines mean something else under each rule (the tax inside the line, or on top of it). A setting changed later must not change how a placed order, its invoice or its refund reads.
- So every reader of an order follows `orders.prices_include_tax`, and the setting is read only where a cart is priced.

Related: docs/memory/workflow/decisions-made-product-331.md, docs/memory/plans/shop-prices-with-tax-rules.md
