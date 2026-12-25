---
name: product-form-rules-column
description: The older cart and express order layouts read form_fields.rules only where the column exists; before that both pages showed "Query failed" between an update's files and its database steps
---

## Why does the read ask for the column?
- `form_fields.rules` comes with 2026.11.0. `get_shopping_cart.php` and `get_express_order.php` named it outright, so on a site whose files were updated before its database steps ran, a cart with a product that has its own form showed only "Query failed" (found with #18258, fixed with #18348).
- Both now select `rules` or `NULL AS rules` by `pg_schema_has('form_fields', 'rules')`, as `includes/fn/content.php` does. Without the column a File Upload field just prints no `accept` list.

## How is it tried on a sandbox?
- Rename the column, delete `pinegrap/data/temp/schema_*.json` (the kept answers), and open `/cart` and `/express-order` with product 35 (M20) in the cart; put the column back and delete the file again.

Related: docs/memory/commerce/product-form-upload-field.md
