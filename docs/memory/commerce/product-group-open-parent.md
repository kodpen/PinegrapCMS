---
name: product-group-open-parent
description: No product group opens under a parent that is gone or in the Recycle Bin (New product, import, template); upgrade step 11.0.347 moves the lost ones of older sites under the root
module: ecommerce
---

## Where does a new group go when its parent is gone or in the bin?
- Under the root group, and the answer says so in one sentence. `pg_catalog_open_parent()` (`includes/fn/ecommerce.php`) decides it: the measure is `pg_product_group_form_parent_ok()`, the one Create Product Group asks, over the parent's row read at that moment (never `pg_catalog_group_map()`, which is kept for the request and does not hold a group made in it).
- With no live root the parent asked for is kept, as a restore keeps it.
- Create and Edit Product Group refuse such a parent instead: their form comes back and another can be chosen. The API and the Workspace refuse it too, before they write.

## Who asks it, and where is the sentence?
- `pg_catalog_variant_set_create()`: `parent_note` in its answer, plain text from `pg_catalog_restore_note()` ("Set was put under Shop: its parent group Office is in the Recycle Bin."). New product (`pg_pb_save_new_product()`) shows it as a notice on Edit Product Group, or on the form's field list.
- The product import (`pg_import_product_category()`): the item's report says "The group chosen for this import is gone or in the Recycle Bin: the categories are under …", once an item. A simple product without categories opens no group: its link to the mapped group is written as before.
- A design template (`_pg_tpl_catalog()`): its groups are looked up by name among the live ones only. One made because its namesake is in the bin ("A new product group Store was made: …") or put under the root is a sentence in `notes` of `pg_design_template_prepare_from()`, shown in the editor's "is ready" message.
- Supplier feed drafts go through the same writer; a set of theirs goes under the root too, without a sentence.

## Which groups does the upgrade step 11.0.347 move?
- `upgrade_2026_11_0_lost_product_groups()`: only live groups whose DIRECT parent is binned or gone, under the root, last in its order, `enabled` as it is. The groups below come along, binned ones are not touched, a site without a live root is left alone.
- The target is `pg_catalog_restore_target()`, asked only for a group whose direct parent is not in the live map: it looks at every group above, so asked for one further down it would lift that one out of its branch.
- The Site Log gets one line: how many, their names, and which are enabled (those show in the shop's top list).
- Each write asks again for the parent it read, because the maps are kept for the request: a second pass writes and logs nothing.

## Which symptom did it fix?
- #18442, #18203: a live group under a binned or missing parent is in neither the catalogue tree nor the Recycle Bin.

Tests: `tests/product_group_open_parent_test.php`.

Related: docs/memory/commerce/catalog-restore-parent.md, docs/memory/commerce/product-group-edit-checks.md, docs/memory/commerce/catalog-variant-set-writer.md
