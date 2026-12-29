---
name: product-group-status-switch
description: update_product_group_status() and its doors (Edit Product Group, variant set, Workspace, API, Catalog Manager Publish/Unpublish of a group): cascade, SEO stale mark, tag cloud, marketplace send
---

## What does switching a product group on or off do?
- `update_product_group_status()` (Enabled switch on Edit Product Group, variant set Enable/Disable, Workspace, API publish, Catalog Manager Publish/Unpublish of a group) reads the groups' and products' `enabled` first (not the audit snapshot, empty while auditing is off).
- A group or product whose `enabled` really changes gets `seo_analysis_current = '0'`; such a product also gets `pg_tag_cloud_follow_products()` and `pg_marketplace_product_changed()`. Unchanged rows are written as before, with no follow-up.
- The legacy cloud rebuild `update_tag_cloud_keywords_for_search_results_page_product_group()` (`includes/fn/seo.php`) inserts no keywords for a disabled product but keeps its xref row, so enabling it brings them back.
- Symptom it fixed: after a group was disabled the SEO column and weak-SEO filters kept the old score, marketplaces kept selling the variants, and the Tag Cloud still offered the hidden products' keywords (the rebuild after the status call and on every group save put them back).

## What does Publish/Unpublish of a group in the Catalog Manager do?
- Since #13649 its group branch calls `update_product_group_status()`: subgroups and products follow (Publish switches the subtree on), the Recycle Bin stays out. Before, only the group's row changed and its variants stayed on sale.
- A selected group under another selected one, and a selected product the cascade wrote, are written once (`pg_explorer_catalog_enable_top_groups()`, `includes/explorer/handle_catalog.php`, tested in `tests/catalog_enable_group_cascade_test.php`). A product the cascade skipped keeps its own write.
- Undo and Redo switch exactly the rows the step changed (#23448): the answer's `switched` names them (`pg_explorer_catalog_enable_switched()`), sent back with `exact`, which calls `update_product_group_status()` with `alone` for each group. Before, Undo of an Unpublish cascaded and put products on sale that had been off before it. Nothing switched, no Undo.
- A product's own Publish/Unpublish and the bulk enable of selected products are unchanged.
