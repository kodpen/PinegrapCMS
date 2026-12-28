---
name: record-list-order-by-stars
description: A record list ordered by the average of its records' star ratings (#19378): one rating a member, the newest; ties, unrated records, the one query behind every average, the classic list
module: comments, widgets, place_list, designer_ai_bind
---

## How is a record's star rating worked out?
- `pg_comment_record_ratings_sql($page_id)`: the published comments with one to five stars on the list's detail page; a member's newest rating of a record counts alone. A comment without stars is no rating, and a newer one that waits for its moderator does not replace the published one.
- A guest names nobody, so each guest rating counts.

## Which query gives an average?
- `pg_comment_ratings_sql($where, $one_each)`, for every average of the product. A test refuses a second one.
- Records: `$one_each` true. Products (`products.rating_avg`): false, as one purchase opens one review and the next order the next: a buyer who bought twice reviewed two purchases, while a record is one thing rated again (`commerce/product-reviews-verified.md`). Counting a buyer once would change the public stars of running shops.
- The newest is the `MAX()` of time, id and stars in one string, so a thread is read once.
- No page, token or structured data shows a record's average.

## How does a list sort by it?
- Order field `comment_rating_average` ("Average star rating", Statistics group), one of `pg_sw_form_order_counters()`; the editor's twin list, the map of places and `bind_list` know it from there. `bind_list` takes it as an order, never as a field to show.
- `pg_sw_counter_order()` answers the terms, one join and `last`. A joined, grouped table is worked out once a query: 5,000 records with 50,000 comments took 80 ms on MariaDB 10.11, the order by number of comments 6 ms.
- An unrated record stands last in both directions. Equal averages: more ratings first, then the list's second order, then the newest record.
- Like the counters it needs the list's detail page; without one the list keeps the date order and the panel says so.

## Does the classic Form List View offer it?
- Yes, in its three order-by fields, by the same terms and join (`get_form_list_view.php`). An order only: `pg_form_list_view_order_fields()` and `pg_form_list_view_order_allowed()` have it, the filters and `get_standard_fields_for_view()` do not. A classic list turned into the widget keeps it (`pg_layout_widget_order_field()`).
- The RSS feed of a list goes by date, whatever the list's order.

## What is left of #19378?
- A like of a record itself: `record-likes.md` (the server part); ordering a list by it follows with the lists step of plan `record-likes`.

Tests: `tests/record_rating_order_test.php`.

Related: docs/memory/designer/record-view-counts.md
