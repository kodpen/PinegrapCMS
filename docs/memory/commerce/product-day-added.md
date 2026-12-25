---
name: product-day-added
description: products.created_timestamp, the day a product was added: who writes it, what a copy, an import and an old product get, the widget fields Date added and Last changed (#18715)
module: product_day_added
---

## Where is the day a product was added kept?
- `products.created_timestamp`, a UNIX time; 0 is not known. `products.timestamp` is the last change and moves with every save. Decision: `workflow/decisions-made-schema-84.md`.

## Who writes it?
- Every place that inserts a product, with the time of the insert: `pg_pb_create_product()` (`product_builder.php`: the product screen, the API, the Workspace and Pinegrap AI, a variant set, a design template's sample products, the WooCommerce and Shopify imports, supplier feed drafts), `duplicate_product()` (`includes/fn/ecommerce.php`: Duplicate, Duplicate Product Group), Duplicate Products (`duplicate_products.php`) and the product file import (`import_products.php`).
- A copy and an imported product get their own moment, never the source's. An import that updates a product, and every other save, leaves the column alone.
- A new writer that inserts into `products` names the column too, through the helpers of `includes/fn/product_day_added.php`.

## What if the update's files are there and its database step is not?
- The helpers name the column only where `pg_schema_has('products', 'created_timestamp')`: before the step a product is saved without a day, and the widgets print nothing for it.

## What do the designed widgets print?
- `^^__created_at^^`, "Date added": the column as `Y-m-d`; empty for a product added before the update (no back-fill: a wrong day is worse than none).
- `^^__updated_at^^`, "Last changed": `products.timestamp` the same way. Symptom before (#18715): "Date added" printed this value, so an old product whose price changed today showed today.
- The day is the site's own (Site Settings > Timezone, set in `init.php`), not the server's or the visitor's: one moment is 23 December in a Los Angeles shop and 24 December in a Tokyo shop.
- A group card in a catalog listing prints nothing for both. Choosing a variant on the product page does not change the two days: they stay those of the product the page opened with.
- The sample products of the classic English starter keep 0: its dump is older than the column.

Related: docs/memory/workflow/decisions-made-schema-84.md, docs/memory/commerce/product-duplicate.md, docs/memory/designer/catalog-listing-system-widget.md
