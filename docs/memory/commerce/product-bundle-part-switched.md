---
name: product-bundle-part-switched
description: A product a bundle holds cannot be switched to a gift card, a recurring payment, a donation or private access; which screens, lists and files refuse it and with which sentence
module: bundle_parts, bundles
---

## Can a product inside a bundle become a gift card, a recurring payment or a donation? (#20155, PR #20176)
- No. The save is refused before anything is written: the sentence the Bundle card gives when such a product is added (`pg_bundle_component_problem()` with `$held`), the names of the bundles that hold it (three, then "and N more"; one in the Recycle Bin is marked) and "Take it out of the bundle before saving."
- Private access is refused the same way. Any other gift a product begins to give (membership days, tickets, a page by e-mail ...) is saved and told: [[product-bundle-parts-told]].
- Before, the save went through: the bundle went on selling, and its buyer got no gift card e-mail and no recurring payment, as completion reads the bundle's own row.

## Where is it asked?
- `pg_bundle_part_refusal($product_id, $change)` in `includes/fn/bundle_parts.php`, with the columns a save writes. A new way to write `gift_card`, `recurring`, `selection_type` or `grant_private_access` on a stored product asks it too; no second list of reasons.
- Edit Product: `pg_pb_bundle_post_problem()`, also while the Bundle card is not posted; "Go back" keeps what was typed.
- The products list's quick edit (Recurring Payment, Selection Type): `pg_pb_quick_update()`, code `bundle`.
- The products sheet: the whole row is left out and named as "Line N: code: ..."; the other rows are imported. An empty cell changes nothing.
- The Workspace's approval and its Undo, and the site API (`PATCH /products/{id}`), know only the Selection Type of these and refuse a donation in `api_product_fields_read()`.
- Edit Products for many and the Catalog Manager's quick edit offer none of the switches; a copy is in no bundle.

## Is a product switched before the check stuck?
- No. The rule is asked only about what the save turns on (`pg_bundle_part_switch_problem()`), so its other values are saved and it can be switched back. The bundle's own screen marks it and refuses its next save.

Tests: `tests/bundle_part_switched_test.php`.
