---
name: variant-set-api-rows
description: POST /product-groups/variant-sets holds its variant rows against each other (#12556): every row names each attribute, no two rows share options
---

## What does the route check across the rows?
- `api_product_group_variant_rows_problem()` in `includes/api/resources/product_groups.php`, called at the end of `api_product_group_variant_rows()`: every row names one option of each attribute any row names, and no two rows hold the same combination. Either answers 422 on `variants`, naming the variant SKUs.
- The rows as the product screen's matrix builds them, and as `pg_pb_variant_set_clash()` keeps a member on Edit Product (`product-screen-save-checks.md`).

## What did it fix?
- Before #12556 the route took both. The storefront picker asks for one option of every attribute, so a variant short of one could never be chosen, and of two variants with one combination only the first was sold.

## Test?
- `tests/api_variant_set_rows_test.php`.

Related: docs/memory/commerce/catalog-variant-set-writer.md, docs/memory/workflow/bug-hunt-areas-mcp-job-product.md
