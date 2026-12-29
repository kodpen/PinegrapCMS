---
name: orders-paged-list
description: Commerce > Orders reads its rows in batches on the server (list table driver); its rights, search, sort, bulk choice over the whole range, and the range that ended in an error
module: order_page_list
---

## How does Commerce > Orders read its rows?
- A hundred at a time through the list table driver (`docs/memory/ui/list-table-driver.md`): `pg_order_page_list_source()` in `includes/fn/order_page_list.php` is the list, `view_orders.php` prints the frame, the figures and the filters.
- Before, every order of the range was printed at once: about 20,000 orders ended in a memory error at 128 MB (#17939). Now a page is about 0.5 MB whatever the range.
- The figures of the header are counted over the whole range in SQL, not from the rows.
- The summary's most sold products are named with `pg_product_title_text()`: `strip_tags()` cut "Cable <5 m" at the "<" (#17977).
- The parcel numbers of a batch are read with one query (`pg_order_page_list_parcel_counts()`).

## Who may read a batch?
- `pg_order_page_list_allowed($user)`, asked by the source on every batch, search, export and bulk choice; the answer is 403 without the right.

## What does the search look in?
- In what the columns show, written as SQL (`pg_order_page_list_search()`): names, numbers, amounts, dates, products, the parcels' tracking numbers (#19390), the pills in the panel's language.
- The cells of other tables are written in two forms, for a short and a long period (`orders-search-speed.md`): a new one goes into both.
- The screen prints no `data-pg-list-search` box, so nobody can type a word: only the list's own `list_table_rows` request, the view export and a bulk choice carry one (seen 2026-12-29).
- Not in relative day words ("Today") and not in the "+N more" of the products.

## How does a bulk action over the whole range work?
- The form posts one `selection` field: the chosen ids, or the filter with the rows taken out of the choice. `pg_order_page_list_selected_ids()` turns it into order ids with the list's own filter.
- Over 10,000 orders the action is refused with a message, never done for a part of them.

## What if a range still ends in an error?
- The filters are kept in the session, with a mark (`view_orders_opening`) that is taken off once the page is ready. An opening that finds the mark forgets the filters (`pg_order_page_list_drop_failed()`), so the next plain visit opens the default range.

Related: docs/memory/commerce/orders-filters-one-module.md, docs/memory/commerce/orders-list-columns.md
