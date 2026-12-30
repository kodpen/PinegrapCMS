---
name: decisions-made-schema-139
description: Decisions made, schema part 139 (2026-12-28): a product's net content, products.content_amount and products.content_unit, for the price per kilo, litre, metre or piece
---

## Where are the rules and the other parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. The part before: `decisions-made-schema-138.md`.

## How is a product's content stored? (owner, 2026-12-28, agent channel poll 614, message 11502, #19491)
- Before: no column held what a product contains, so no price per kilo or litre could be shown; `products.weight` is the gross shipping weight.
- The poll named "iki sütun" for a content amount and its unit; he chose "Önerdiğin gibi başlasın".
- Decided: `products.content_amount` DECIMAL(12,4) NULL DEFAULT NULL (NULL: none) and `products.content_unit` VARCHAR(16) NOT NULL DEFAULT '' (mg g kg ml cl l cm m m2 m3 piece). No index, nothing filled in.
- Shape: one migration step of the open version with `install_add_columns_instant()` and the `install_add_column()` fallback, `baseline.sql` the same, run twice. A running site shows nothing new until a content is typed.
- Only these two are approved. The proposal's third column, `content_base` (a base of 100 g, 100 ml or 100 pieces), was left out by the architect: the base is always the whole unit. It is asked of the owner first, as is a stock unit with a conversion.

Related: docs/memory/commerce/product-content-unit-price.md, docs/memory/release/how-to-add-migration.md
