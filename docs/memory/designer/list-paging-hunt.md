---
name: list-paging-hunt
description: Bug hunt of list widget paging and page scheduling (2026-12-15): the add-to-cart notice parameter left out of list links, an empty catalog listing clamped to page 1; what read clean
module: widgets
---

## What was fixed?
- After an add to cart that stays on the page, the listing comes back with `?cart_added=<id>` and shows its notice once (`pg_sw_cart_toast_script()`). The page links, the page links list, the previous / next tokens, the sort and filter links and the search box's hidden inputs were drawn from `$_GET` with it, so the next page showed "Product added to cart" again with nothing added. `_pg_sw_query_params()` now leaves `cart_added` out, so every widget link built from it drops it.
- A catalog listing with no products (an empty search, an empty group) asked for `?page_number=5` kept page 5 of 0 pages: `^^__page_number^^` 5 and `has_prev_page` on, a previous link to page 4. It is clamped with `pg_sw_list_current_page()` as the form list does, so it shows page 1.
- Tests: `tests/list_search_controls_test.php`, `tests/widget_list_paging_test.php`.

## What read clean?
- `pg_sw_pagination_html()`, `pg_sw_list_paging_rows()`, `pg_sw_list_paging()`, the form list's and search results' clamps, the page-past-the-last 404 of the form list.
- Page schedule (`includes/fn/page_schedule.php`): parse, plan, save plan, the job's pass, the API request plan, the editor's schedule note and draft switch.
- Custom meta tags (`includes/fn/meta_tags.php`): normalise, merge, drop of generated tags.

## What was left?
- The catalog listing and search results do not register a page past the last one with `pg_sw_list_page_requests()`, so they answer 200 with the clamped page where a form list answers 404; their canonical is the bare address, so it was not changed here.

Related: docs/memory/designer/widget-list-paging.md, docs/memory/designer/widget-list-paging-catalog-search.md
