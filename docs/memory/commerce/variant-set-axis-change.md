---
name: variant-set-axis-change
description: How an operator adds an attribute (axis) to a live variant set or takes one away, and what the member and group saves refuse on the way (#17016)
module: variant_set_members
---

## How is an axis added to a live set?
- Adding Size to a Colour set: first give each member a Size option on Edit Product (accepted: Size is outside the set, and members are compared on Colour only), then add Size on Edit Product Group.
- Edit Product Group lists every attribute the members have, so Size shows once a member has it; saving posts it and the members are held against Colour + Size.
- Added first, every member lacks Size: refused with "The attributes of this variant set cannot change while its products do not fit them." and the members named.

## How is an axis taken away?
- Edit Product Group lists what the member products carry and has no button to take an attribute off: it leaves the list once no member has an option of it and the group is saved (#19814). The rows of `product_groups_attributes_xref` hold the order of a group's attributes, not its axes.
- On a live set Edit Product refuses to take the option off a member ("choose one option of each of its attributes"). The order that works: save the group as a category (Display Type browse), take Size off each product, save the group as a set again.
- The last save is refused while two members fall on one combination (Red-S and Red-M on Colour alone): take the extra one out of the group first.
- An option outside the set is no error.

## Why?
- Architect (2026-12-20, agent channel message 4522): the attribute change is checked like a switch to `select`, and growing a set must stay possible in two steps.

## Test?
- `test_variant_set_adding_an_axis_to_a_live_set` in `tests/variant_set_members_test.php` walks both orders through `pg_product_group_form_variant_set_refusal()` with a test reader.

Related: docs/memory/commerce/variant-set-group-switch.md, docs/memory/commerce/variant-set-member-api-hold.md
