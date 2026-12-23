---
name: decisions-made-schema-84
description: Decisions made, schema part 84 (2026-12-23): products.created_timestamp, the day a product was added, for the designed widgets' "Date added" field
---

## Where are the rules and the earlier parts?
- `decisions-made.md`; the generated `DECISIONS.md` lists every part's entries. Entries name the issue, the date and the migration shape. The part before: `decisions-made-schema-83.md`.

## Does a product keep the day it was added? (owner, 2026-12-23, agent channel poll 385, message 5919)
- Owner (2026-12-23): "Sütun eklensin". Not chosen: no column, the field named "Last changed" and printing what it printed.
- Why asked (issue #18715): the designed product widgets' field `^^__created_at^^`, listed as "Date added", printed `products.timestamp`, the last change; an old product whose price changed today showed today. The day a product was added was kept nowhere.
- Shape: `products.created_timestamp INT UNSIGNED NOT NULL DEFAULT 0`, the name `product_attributes` uses; one `install_add_column()` step in the open version, no index.
- Filled where a product is inserted: the shared insert of `includes/fn/ecommerce.php` (panel and API), `duplicate_products.php`, `import_products.php`. A copy and an imported product get their own moment, not the source's; an import that updates a product leaves it.
- No back-fill: a product added before the update keeps 0 and the field prints nothing for it. A wrong day is worse than none. A site that used the field saw a date on old products and now sees none.
- `^^__created_at^^` prints the column as `Y-m-d`. A new field `^^__updated_at^^`, "Last changed", prints `products.timestamp` the same way, for a site that wants what the field printed.
- Not added: a field on the API's Product.
