---
name: product-variants-hunt
description: Bug hunt of product variants and variant sets (2026-12-11): the designer picker's order, API price rule values and group name, the API set check left as an issue, what read clean
module: widgets_catalog
---

## What was fixed?
- The designer catalog detail widget's variant picker listed the attributes by id and each attribute's options in the order the products named them; the classic page follows the set's attribute order and the options' sort order. `_civ_variant_attr_order()` now sorts both (attributes the set does not list last, ties by id). Test: `tests/catalog_variant_picker_order_test.php`.
- POST /product-groups/variant-sets answered 201 for a price rule option the normalizer drops (a factor of 0 or below, a set amount below 0, a percent below -100, no `option_id`): the variant was priced as if it had no rule. `api_product_group_price_rule_dropped()` refuses it with 422 on `price_rules`. Test: `tests/api_variant_set_rows_test.php`.
- The same route checked an untrimmed `short_description` for 409 `name_taken` and wrote the trimmed one, so " Tee" next to a group "Tee" went through. It trims first.

## What was left?
- #15098: PATCH /products `attributes` and POST /product-groups/{id}/products do not hold a set member's options against the set, as Edit Product does (`pg_pb_variant_set_clash()`). `products.php` and `product_builder.php` were held by other open PRs.
- `pg_pb_variant_set_problem()` (`product_builder.php`) counts disabled and binned members as siblings, so a binned member's combination cannot be given to another; left while #15022 holds the file.
- The designer picker still preselects the first member's options, not the set's default options (`product_groups_attributes_xref.default_option_id`); that is how Branch B picks its product, not a slip.

## What read clean?
- `pg_variant_price_compute()` order and rounding, the too-large check, `pg_catalog_variant_set_check()`, `_priced()`, `_product()` and the writer; the API's row checks (lengths, SKU twice, missing and clashing rows, stock range).
- `_civ_variant_no_value_fill()` and the classic page's No Thanks query; binned products are off both pickers through `enabled`.
- `pg_variant_set_copy()`: columns, template, options, triggers, field links.
- `api_product_group_extras()`: attributes once per group, options `in_use` for the one group read with options.
