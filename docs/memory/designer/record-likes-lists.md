---
name: record-likes-lists
description: The likes of records in lists: record_like_count on a Form List View's cards, the order "Number of likes" of the designed and the classic list, like_count in the API, what the order costs
module: record_likes
---

## How does a card show the likes?
- The value `record_like_count` in a Form List View: formatted, '' at none, so "Show only when a value…" with "is not empty" hides the words beside it. `pg_record_like_counts($ids)` reads the page's records in one query, only when a card prints the value. A form's own field of that name keeps it.
- No like button on a card: liking happens on the record page (`record-likes-page.md`).

## How does a list order by likes?
- Order field `record_like_count` ("Number of likes"), one of `pg_sw_form_order_counters()`: a counting subquery in `pg_sw_counter_order_sql()`. Like the other statistics it needs the list's detail page; without one, or before the table is there, the date order stays.
- Equal numbers: the list's second order, then the newest record.
- The Studio's sort menus, the map of places and `bind_list` take it from the same list.

## The classic Form List View?
- An order in its three order-by fields and never a filter: `pg_form_list_view_counted_orders()` holds it with the star rating. A classic list turned into the widget keeps it.

## The API?
- `like_count` of a form submission, an integer, read only, in the list and on one record. Fediverse likes are not in it.

## What does the order cost?
- 10,008 records with 399,851 likes, MariaDB 10.11 (2026-12-28): the page took 88 ms ordered by likes, 33 ms by date, the same number of queries. MySQL 8 not measured.

## What is left out of record likes?
- A like button on a list's cards; likes by visitors who are not signed in.
- Following a member and a viewer's filter (#6296): after 2026.11.0, the owner's choice of 2026-12-28 (`workflow/decisions-made-product-415.md`).

Tests: `tests/record_likes_list_test.php`.

Related: docs/memory/designer/record-likes-page.md, docs/memory/designer/record-likes-rules.md, docs/memory/designer/record-list-order-by-stars.md
