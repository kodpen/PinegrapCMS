---
name: bug-hunt-areas-mcp-job-product
description: Job hunt mcp-job-product (2026-11-29, #12556): a product with variants walked through the MCP tools; two faults fixed, the price in a second market is the gap
---

## What was hunted?
- The job of `bug-hunt-areas-14.md`: add a product with three pictures, two attributes that make variants, stock a variant and a price in a second market, then publish it. Written from `tools/list` (`includes/mcp/tools.php`) first, then each route read against the panel.
- No sandbox or live site: every call below was only read; the two fixes are covered by `tests/api_variant_set_rows_test.php`.

## Which calls does the job take, in order?
1. `files_create` three times, `image_profile` product, bytes or `source_url`: the answer's `name` or `url` is what `images` takes later.
2. `product_attributes_list`, then `product_attributes_create` twice (say colour and size, `options` as `{label}`): the answer lists each option's id.
3. `product_groups_list` for a parent, optional.
4. `product_groups_variant_sets_create`: `name`, `images` (main photo first), `price` or each variant's `price`, `variants` with the `{attribute_id, option_id}` pairs, `inventory` and `inventory_quantity`; `enabled` left off. The answer gives `product_group` and `product_ids` in the order of `variants`.
5. `inventory_write` on one variant id, `op` set: a set also switches tracking on.
6. The second market's price: no tool (see the gap).
7. `product_groups_update` with `enabled` true: runs down to the set's products, as the group screen's Publish does.

## What was fixed?
- `POST /product-groups/variant-sets` took two variants with the same option pairs, or a variant naming fewer attributes than the others: the picker asks for one option of every attribute, so a short variant could never be chosen, and of two equal ones only the first was sold. `api_product_group_variant_rows_problem()` refuses both with 422, as the screen's matrix and `pg_pb_variant_set_clash()` keep them.
- The attribute route sent a client to `POST /products` for the options, and `products_create` called the pairs "the variant's": a client following them made loose products without a picker. Both now name `POST /product-groups/variant-sets`. `products_update` keeps its text: its tool sits at the 4,096-byte budget.

## What is the gap?
- Step 6: Edit Product's "Prices by market" card writes `market_prices` (`commerce/market-prices.md`); no route reads or writes a product's market price, no route lists the markets, and `products_get` does not show one. The job stops there.

## What read clean, and what takes two calls?
- `files_create` checks the bytes; files land in the applications' folder, not the product screen's folder choice.
- Publishing, the stock set, the attribute's option checks, the variant set's SKU, length, rule and parent checks.
- A variant's own pictures, weight, size or tax rate: the set route takes none; one `products_update` per variant after it.

Related: docs/memory/workflow/bug-hunt-areas-14.md, docs/memory/workflow/bug-hunt.md, docs/memory/commerce/catalog-variant-set-writer.md
