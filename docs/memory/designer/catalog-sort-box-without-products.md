---
name: catalog-sort-box-without-products
description: When a Catalog List draws its sort box: only with two products or more to sort, never above group cards alone; what ?sort= does there, the chip, the toolbar (#24280)
module: widgets_catalog
---

## When does the Catalog List draw its sort box?
- With the setting on and at least two products found: `pg_catalog_sort_shown()` (`widgets_catalog.php`). The count is that of the products; group cards and the sets of a "variant sets" list are not in it.
- Architect (2027-01-01): without a product to sort the box does not come. The groups stay in the order the shop gave them, which is given on purpose.
- One product alone: no box either, it has no other order.
- Groups and products on one page: the box stays and sorts the products; the group cards before them keep their order.

## What is left where the box stood?
- Nothing: the box is the server's own, in the toolbar row with the ready-made search box and Filters button. With none of the three the row is not drawn. No binding or token places a sort box in a design.

## What does ?sort= do on a page without the box?
- Nothing to the cards. The links into the groups, the breadcrumb and the filter forms take it along as before ([[catalog-filter-into-groups]]), so a group opens sorted.
- Its "Sort: …" chip goes with the box; the chips of the other filters, "Clear all" and "Clear Filters" stay, also where a filter or a search leaves no product.

## What did it look like before?
- A shop page of categories alone offered "Price: Low to High" and nothing moved.

## And the classic catalog pages?
- They have no sort box.

Tests: `tests/catalog_sort_box_test.php`.

Related: docs/memory/designer/catalog-filter-into-groups.md, docs/memory/designer/catalog-listing-subtree-sort.md
