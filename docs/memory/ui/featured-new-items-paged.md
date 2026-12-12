---
name: featured-new-items-paged
description: Edit Featured & New Items draws one page of 100 rows from the server (view, search, page in the address), so a save never passes max_input_vars; the empty state on All (#15118)
module: ecommerce
---

## How does the screen list thousands of products?
- The view (All / Featured / New), the search and the page are in the address (`?show=featured&query=lamp&page=2`, `pg_featured_new_view_params()` / `pg_featured_new_view_query()`) and drawn on the server; only one page of 100 rows is drawn and posted (`pg_featured_new_page()`).
- Before (#15118): every row was drawn and every box posted. With thousands of products the page was slow, and past `max_input_vars` (1,000 by default) PHP cut the post short and featured / new choices were lost. A page now posts at most about 200 boxes; the `max_input_vars_test` guard stays.
- This replaces the browser search of ER10 (rows hidden with `row.hidden`, live counts); the rest of ER10 is in `ui/featured-new-items-ease-round.md`.

## Which rows does a view or a search list?
- Featured with no search lists the featured rows flat, in their places (`pg_featured_new_place_rows()`, ES12, `chosen-list-drag-order.md`).
- `pg_featured_new_visible_rows()`: All with no search lists every row. Featured with a search lists rows featured as stored, New rows with a New on Date as stored; a search needs every word (`pg_list_search_terms()`, any case, the Turkish i folded by `pg_list_search_fold()`) in "name - short description". A found row brings the groups above it; the root group is never found.
- A page after the first is led by the groups above its first row (`pg_featured_new_page()`), so its products are never read without their group.
- A product chosen in "Feature a product" (`?product=42`, `pg_featured_new_product_rows()`) lists only its rows with the groups above, whatever the view; a segment leaves it (`picker-product-kind.md`).
- The segment counts are the stored rows (Summary's Featured / New), not what is typed.

## What does Save change, and where does it go back to?
- Only the rows of the page it was posted from: the save skips an item whose boxes were not posted (`pg_featured_new_item_posted()`), so rows on other pages keep what they have. Field names, values and what the catalog page reads are unchanged.
- The form's action carries the view's address, and the save (and an error) goes back to the same view and page.

## What keeps unsaved boxes?
- The segments, Previous / Next and the search are links or a GET form (`#pg_fn_filter`, outside the save form; its fields carry `form="pg_fn_filter"`). Leaving a page with a changed box asks first ("Leave without saving the boxes you changed?", `assets/js/featured_new_items.js`, a box's value against its `defaultValue`).

## What does an empty view show?
- With no product group and no product, every view shows the look's empty state (`.pg-card-inner` + `.ws-empty`): "No product or group yet. Add products in Products, then feature them here." An empty search or view says what to do, in the same box.

Tests: `tests/featured_new_items_test.php` (`test_featured_new_visible_rows`, `test_featured_new_page`, `test_featured_new_view_params`). Related: docs/memory/commerce/featured-new-items-catalog-and-save.md, docs/memory/ui/list-and-table-screens.md
