---
name: variant-set-member-api-hold
description: POST /products, PATCH /products/{id} and POST /product-groups/{id}/products hold a variant set member's options against the set (#15098, #15184): 422, module, what remains
module: variant_set_members
---

## What do the API calls refuse?
- `PATCH /products/{id}` with `attributes` or `group_ids`: when the product is (after the write) in a variant set (`display_type = 'select'`), its options must name one option of every set attribute, and no other member may have the same options on the set's attributes.
- An option outside the set is accepted (#17016); two members apart only on it clash, the picker cannot tell them apart. 422 on `attributes`, or on `group_ids` when only the groups were sent. A set it was already in with an unchanged choice is not checked (an old clash still saves other fields), as on Edit Product.
- `POST /product-groups/{id}/products` into a variant set: each product in `add` is held against the members and the products before it in the list; a product in `remove` of the same call no longer counts. 422 on `add` (the route has no `product_ids` field), nothing written.
- `POST /products` with `group_ids` naming a variant set: the new product's `attributes` are held against each set's members (#15184). 422 on `attributes` when they were sent, else on `group_ids`; nothing written, the check runs before the dry-run stop.
- A product with no options at all is refused into a set that varies on anything.
- The group screens refuse a group switched to `select` with clashing members: `variant-set-group-switch.md`.
- The sentences are the product screen's (`pg_variant_set_fit_sentence()`); the add route's starts with the name of the product of the list that failed (`pg_variant_set_member_sentence()`, #17021).

## Where is the check?
- `includes/fn/variant_set_members.php`: `pg_variant_set_member_fit()` (pure), `pg_variant_set_combination()`, `pg_variant_set_member_check()`, `pg_variant_set_new_members_problem()` / `_problems()`, `pg_variant_set_group_add_problems()`, `pg_variant_set_new_product_problem()` (a product not yet written, against several sets), readers `pg_variant_set_group_ids()`, `pg_variant_set_shape()`, `pg_variant_set_product_options()` taking `api_rows` / `db_items` as the reader.
- `pg_pb_variant_set_clash()` and `pg_duplicate_products_leaves_set()` return `pg_variant_set_member_fit()`'s answer.
- `pg_variant_set_sets_to_hold()` (pure): every set the product is in after the save, but one it was already in with an unchanged choice.
- Callers: `api_products_variant_set_hold()` and `api_products_create_variant_set_hold()` (`includes/api/resources/products.php`), `api_product_groups_products()` (`product_groups.php`), `pg_pb_variant_set_problem()` (`product_builder.php`).

## Why?
- Before #15098 both calls wrote any combination: of two members with one combination the storefront picker sold only the first, and a member short of an attribute could never be picked.
- Architect (2026-12-12): refuse with 422 and the screen's sentences, the check in a new `includes/fn/` module, `product_builder.php` left untouched.

## What remains?
- Edit and Create Product hold through this module since #17021 (`product-screen-save-checks.md`).
- The catalog explorer's bulk "Add to group" and its paste, and the Workspace product group change `add`, hold through `pg_variant_set_group_add_problems()` since #17053 (`variant-set-members-hunt.md`).
- `POST /product-groups` with `product_ids` cannot make a set: the route has no `display_type` field and `pg_catalog_group_insert_sql()` always writes `browse` (`tests/catalog_group_writer_test.php` holds it). Such a group becomes a set only by the switch below.

## Test?
- `tests/variant_set_members_test.php`.

Related: docs/memory/commerce/variant-set-group-switch.md, docs/memory/commerce/variant-set-api-rows.md, docs/memory/commerce/product-screen-save-checks.md
