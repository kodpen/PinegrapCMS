---
name: import-set-one-category
description: Shop import: which one category a product with variations goes into, what the report says of the others, and what the product group row's empty choice means
module: importers
---

## Which category does a product with variations go into?
- One: a variant set is a product group and has one parent. `pg_import_product_set_category()` takes the first category no other of them lies under: a file that names "Clothing, Clothing > Tees, Gifts" puts it into Clothing > Tees.
- The report names the rest: "it is in Clothing > Tees, and not in Gifts". An upper category of the chosen one is not named, as the set is found there too. No group is made for the others.
- Before (2027-01-01) it went into the first named, often the upper one; the others were made as empty groups, and nothing said so.
- A set with one variation left is a simple product and goes into all of them.

## What does "Product group the categories go under" mean when nothing is chosen?
- "At the top of the catalog". A shop page lists one group and what is below it, so with a page for a group "Shop" nobody sees the products: the help text under the row says it (`pg_import_product_group_row()`, one row for WooCommerce, Shopify, Squarespace and Webflow).
- Before, the empty choice read "Leave out", though the categories are made.

Tests: `tests/imported_shop_following_months_test.php`.

Related: docs/memory/platform/import-woocommerce.md
