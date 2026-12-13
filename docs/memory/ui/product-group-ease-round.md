---
name: product-group-ease-round
description: Ease round ER6 of Create and Edit Product Group: "Products to Include" searched by name, All / Chosen, the chosen products as tags; what stopped the job, what was left
---

## What stopped the job "make a group and put five products in it"?
- The card listed 50 products (Edit 20) as ticks with no search: a product past them was reached only by pressing "Load More Products" again and again and reading every row.
- Nothing said what was ticked: the five chosen sat scattered among a hundred rows, and on Edit the members were only the top rows until something was loaded.
- Select All ticked every loaded row, not the ones a person looked at.

## How is the card laid out now?
- Head: title, one line of help, a search box (`pg-input pg-input-sm` with the search icon, no `name`, so nothing new is posted) and the segmented control All / Chosen with the count of the rows Chosen shows, child groups included (`pg-seg`, `pg-seg-count`).
- Under it the chosen products as tags (`ws-bar-tags` / `ws-bar-tag` from Design examples' "Screen bar with filters"), the first twelve with an "x" that unticks; "n more" opens Chosen. A long name is cut with an ellipsis, its title the full name.
- Typing filters the rows by the ID / SKU and the short description (the Product screen's "Product Name") at once; while products are still unloaded, the picker's product kind is searched after 300 ms and `get_unselected_products` with `ids` brings the rows the table lacks, deduped by the tick box like Load More (ES11, `picker-product-kind.md`). Enter searches and never submits; Escape empties it.
- Select All ticks only the rows shown (search and Chosen). A child group row counts as chosen. Load More is hidden while a search or Chosen is on. A hidden status line announces the count found.
- Classes of its own only place things: `.pg-group-pick-*` in `backend.src.css`.

## What stayed the same?
- Every posted name (`products[]`, `sort_order_product_N`, `sort_order_product_group_N`), the save, the limits, the API: `tests/product_group_pick_test.php` pins the posted name set. Rows from a search are ordinary rows, as Load More's.

## What was left for a second round?
- The Sorting column's free number: done in ES12, a drag order in Chosen (`chosen-list-drag-order.md`).
- The first-visit guided tour covers the screen at first open (by design of the tours).
- The rest of the form was reworked by the second round (`product-group-cards-ease-round.md`).

Related: docs/memory/ui/product-group-cards-ease-round.md, docs/memory/ui/product-group-shared-form.md, docs/memory/ui/panel-ease-round-rules.md
