---
name: bug-hunt-areas-catalog-manager
description: Bug hunt of the Catalog Manager write paths (2026-12-05, PR #13647): paste and its Undo, membership removal, Publish, restore; six faults fixed, one issue opened, what read clean
---

## What was the area?
- `includes/explorer/handle_catalog.php` whole: listing (group, All Products, Variant Sets, Recycle Bin), tree, New Product Group, rename, Remove From This Group, pages, paste, recycle, restore, purge, Publish/Unpublish. Code only; no sandbox run (no screen changed).
- Earlier hunts not repeated: `bug-hunt-areas-file-manager.md`, `bug-hunt-areas-products-bulk-edit.md`.

## What did it fix?
- A cut of several groups whose later group was refused (target inside it, or the root) answered the refusal after the earlier groups had moved, with no Undo step and no search page rebuilt. Now `pg_explorer_catalog_paste_refusal()` checks every group before the loop; the root's refusal reads "The root product group cannot be moved." (it said "could not be deleted").
- Undo of a product cut into a group that already listed it took it out of that group too; a cut from All Products left no Undo step. Now `pg_explorer_catalog_product_paste_undo()`: a copy back when the target listed it, `membership_remove` when the paste added a listing with no source.
- A product cut out of a group, or taken out with Remove From This Group, left its keywords in the cloud of search pages covering only that group. Now the source group is in `pg_explorer_catalog_paste_cloud_groups()`, and the removal rebuilds the group's pages when a row went.
- Publish/Unpublish of a product left the tag cloud as it was. Now `pg_pb_sync_tag_cloud_keywords()` when `enabled` changes.
- A restored group kept the SEO score worked out while binned. Now `seo_analysis_current = '0'` with the restore.
- A paste listed a product deleted or binned since the cut or copy and counted it. Now skipped.
- Tests: `tests/catalog_manager_paste_test.php`.

## What was left?
- #13649: group Publish/Unpublish flips the group's own row only; the edit screen's switch (`update_product_group_status()`) cascades to subgroups and products. Changing it changes what Unpublish does to unselected products: a behaviour question.
- Purge all counts binned subgroups as well as the tops the bin lists, so the "N item(s) were permanently deleted" number can be above the bin's count: wording only.

## What read clean?
- Listing and bin badge (top groups only), bin days left, rename (live rows, address only for the placeholder name, SKU clash check), New Product Group (address unique, short description), recycle (root refused, subtree, bundle component), product restore (bin only), purge (bin rows only), group copy ring check.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/commerce/products-list-bulk-writes.md
