---
name: bug-hunt-areas-variant-sets
description: The variant sets bug hunt (2026-12-10): two faults fixed in the Variant Sets list's Delete and Enable/Disable, what read clean in the list, the action and the set copy
module: variant_set_list
---

## Which area did the hunt read?
- `variant_set_action.php`, `includes/fn/variant_set_list.php`, `includes/fn/variant_set_copy.php`, the list screen `pg_pb_variant_sets_screen()` and the set helpers `pg_pb_delete_variant_set()` / `pg_pb_bin_variant_set()` in `product_builder.php`, the callers of the copy (`duplicate_product_group.php`, `pg_catalog_copy_group()`). Tests: `tests/variant_set_list_test.php`, `tests/variant_set_copy_test.php`.

## What did it fix?
- Delete on the Variant Sets list names the products it left because they are part of a bundle ("N products stayed because they are part of a bundle…", `pg_bundle_bulk_delete_refusal()`), as the product list and the Catalog Manager do. The set helpers return them as `kept`; the notice and errors come from `pg_variant_set_delete_messages()`. Before, they were dropped from the count without a word.
- The action takes only sets outside the Recycle Bin (`pg_catalog_bin_live_sql('product_groups')` in its id check). From a list opened before a set was binned, Enable/Disable said "1 variant set was updated" though the status helper skips a binned group, and Delete answered that it was the root product group.

## What read clean?
- The copy: group columns, template fields, options with a target field, triggers, the name-order links of product copies' fields (`duplicate_product()` drops `template_field_id`). The list's counts and price span (binned variants left out, minor units through `prepare_amount()`), escaping in the cells, the filters, the bulk buttons' posting, the token check, the status cascade.

## What was left?
- Nothing opened as an issue.
