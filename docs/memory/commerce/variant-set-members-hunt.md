---
name: variant-set-members-hunt
description: Bug hunt of variant set members (#17021) and its follow-up: the product screen's group box, explorer bulk add, paste and Workspace add held; what read clean
module: variant_set_members
---

## What was fixed?
- Edit and Create Product wrote the group box's links (`catalog_group_ids`) without the set check: a product joined a variant set with a clashing combination, an attribute from outside or no options, and a member in two sets was held against the first only. `pg_pb_variant_set_problem()` now holds every set after the save (`pg_variant_set_sets_to_hold()`), as PATCH /products does. Test: `tests/variant_set_members_test.php`.
- POST /product-groups/{id}/products answered 422 on `add` with no word of which product of the list failed; the sentence starts with its name (`pg_variant_set_member_sentence()`).

## What was fixed after it (#17015, #17016)?
- The catalog explorer's bulk "Add to group" puts into a variant set only the products that fit (`pg_variant_set_group_add_problems()`): the others keep the rest of the edit, get no group row and are named after "These products were not added to the variant set, because they do not fit its other products:"; the answer is `partial`, with `set_refused` (their ids).
- A product pasted (cut or copied) into a set that it does not fit is refused alone: not added, not cut from its group, named in the toast with the same sentence.
- The Workspace product group change `add` is refused in its check (`ws_change_group_add_refusal()`, the first product by name, as the API) and held again when approved.
- Edit Product Group checks a set whose attributes change (`variant-set-group-switch.md`); members are compared on the set's attributes only and an option outside the set is no error.

## What read clean?
- `_member_check()` on a set with no attributes (no warning), `_new_members_problem()` with a product removed in the same call, `_switch_problems()` order and naming, `_switch_checked()`.
- POST /products and PATCH /products: field of the 422 (`attributes`, else `group_ids`), the check before the dry-run stop.
- Reads are batched: one query for the set's attributes and one for its members' options per set, none per member.
- Disabled and binned members still count as siblings: the module reads them on purpose, so a binned member's combination is free again only once it leaves the set.
- Edit Product > Duplicate drops the copy's set links (decision #6524); Duplicate Products keeps one only when its combination fits.
- The Workspace product card holds options against each set whenever options are in a change.
