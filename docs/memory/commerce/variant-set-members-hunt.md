---
name: variant-set-members-hunt
description: Bug hunt of variant set members (2026-12-19, #17021): the product screen's group box held, the API add refusal naming the product, what read clean, what was left
module: variant_set_members
---

## What was fixed?
- Edit and Create Product wrote the group box's links (`catalog_group_ids`) without the set check: a product joined a variant set with a clashing combination, an attribute from outside or no options, and a member in two sets was held against the first only. `pg_pb_variant_set_problem()` now holds every set after the save (`pg_variant_set_sets_to_hold()`), as PATCH /products does. Test: `tests/variant_set_members_test.php`.
- POST /product-groups/{id}/products answered 422 on `add` with no word of which product of the list failed; the sentence starts with its name (`pg_variant_set_member_sentence()`).

## What was left?
- #17015: the catalog explorer's bulk "add to group", its paste and the Workspace group add put a product into a set unchecked.
- #17016: Edit Product Group saves a set's changed attributes with unchanged members unchecked; whether to refuse or warn is a decision.

## What read clean?
- `pg_variant_set_member_fit()` against the screen's `pg_pb_variant_set_clash()`, `_member_check()` on a set with no attributes (no warning), `_new_members_problem()` with a product removed in the same call, `_switch_problems()` order and naming, `_switch_checked()`.
- POST /products and PATCH /products: field of the 422 (`attributes`, else `group_ids`), the check before the dry-run stop.
- Reads are batched: one query for the set's attributes and one for its members' options per set, none per member.
- Disabled and binned members still count as siblings: the module reads them on purpose, so a binned member's combination is free again only once it leaves the set.
- Edit Product > Duplicate drops the copy's set links (decision #6524); Duplicate Products keeps one only when its combination fits.
- The Workspace product card holds options against each set whenever options are in a change.
