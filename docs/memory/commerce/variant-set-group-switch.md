---
name: variant-set-group-switch
description: Add/Edit Product Group refuse a group made a variant set, or a set whose members or attributes change, while its products clash or lack a set attribute (#15184, #17016)
module: variant_set_members
---

## What is refused?
- Edit Product Group: a save that leaves the group `select` and either switched it to `select`, changed its members or changed the set's attributes (one added or taken away; order aside). The members after the save (ticked ones in, removed ones out, binned ones kept) are held against each other and the set attributes the form posts. Refused before anything is written: `mark_error('display_type', …)`, back to the form.
- A `select` group saved with the same members and attributes is not checked: an old clash still saves the other fields, as on Edit Product and PATCH /products.
- Members are compared on the set's attributes only: Red-S and Red-M in a Colour set clash.
- Add Product Group with Display Type select and products ticked: the same check with no set attributes (a new group stores none), so two products of one combination, or one with no options beside one with some, are refused.
- The sentence: "This product group cannot be a variant set while its products do not fit together." (for a set whose attributes changed: "The attributes of this variant set cannot change while its products do not fit them.") then each product that does not fit by name with the product screen's sentence (`pg_variant_set_fit_sentence()`), the first five and "and N more.".
- Of two members with one combination the one with the higher id is named, pointing at the other.

## Where is the check?
- `includes/fn/variant_set_members.php`: `pg_variant_set_switch_checked()` (when; `pg_variant_set_attributes_changed()`), `pg_variant_set_switch_problems()` (pure: members in id order, each against the fitting ones before it; a member with no options named whenever the set varies on anything), `pg_variant_set_switch_sentence()`.
- `includes/forms/product_group_form.php`: `pg_product_group_form_variant_set_refusal()` (reads options, writes nothing; takes the stored set attributes, which `edit_product_group.php` reads from `product_groups_attributes_xref`), `pg_product_group_form_members_after()`, `pg_product_group_form_posted_attribute_ids()`.
- `PATCH /product-groups/{id}` and `POST /product-groups` have no `display_type` field, so the API cannot make a set; the screens are the only switch.

## Why?
- Before #15184 the switch saved any members: the storefront picker sold only the first of two members with one combination, and a member short of an attribute could never be picked.
- Architect (2026-12-12): the switch is refused, not saved with a report, since saving would put on sale the member that cannot be bought. Checked on Edit Product Group, not in `product_builder.php`.
- Architect (2026-12-20, agent channel message 4522): a `select` group whose set attributes change goes through the switch's check and is refused when the members do not fit; only the lead sentence differs. An unchanged set is not checked. Members are compared on the set's attributes only, on every path; an option outside the set is no error. The API is unchanged.
- Before #17016 a changed attribute list saved unchecked. Adding or removing an axis: `variant-set-axis-change.md`.
- Edit Product Group used to drop the group's extra pictures before any refusal (name, parent, this one); they are now removed only by a delete or right before the save writes them again.

## Test?
- `tests/variant_set_members_test.php` (`test_variant_set_switch_*`), `tests/product_group_form_test.php` (members after the save, posted attributes).

Related: docs/memory/commerce/variant-set-member-api-hold.md, docs/memory/commerce/variant-set-axis-change.md
