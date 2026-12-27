---
name: order-report-filters
description: Order Report filters: each Field's column, one with no field refused, "does not contain" on lines (none may match), a saved Card Number value shown as the person may see it
module: order_report
---

## Which column does a filter compare?
- `pg_order_report_filter_column($field, $from, $to, $user)` (`includes/fn/order_report.php`): `orders.*` for the order's own fields, `order_items.product_name` for Product Name, `ship_tos.*` for the Shipping fields, the order date in site time (`pg_site_time_sql()`), the card number as shown. `''` for an empty or unknown field.
- Every field the filter row offers has a column (`tests/order_report_filters_test.php` reads the screen's `$field_options`).

## What do the Card Number filter and level read?
- The number as the screen shows it to that person: `pg_order_card_number_sql($user)`, the Orders list's own rule (`orders-filters-one-module.md`), for every operator. A new reader of `orders.card_number` that filters, sorts, counts or groups uses it too.
- "Summarize by Card Number" has one group for each number shown: a masked level is left out of the query's ORDER BY, each row's value goes through `pg_order_card_number_shown()`, then `pg_order_report_sort_names()` puts the groups in order. For whoever may see card data the query is the plain column.

## What happens to a filter with no field?
- The WHERE loop skips it, so a report stored with `field = ''` (the ENUM takes it) opens; it showed "Query failed." on every open, from `IFNULL(, '')` (PR #10381).
- The save refuses it with "Please select a field for each filter.", the visitor report's message (`visitors/visitor-report-filters-and-form.md`).

## How do the Phone filters compare?
- `pg_order_report_compare_sql()`: the value as typed, or the same number written another way, any country's (calling code, 0, spaces). "Contains" looks for its national part, "is equal to" for the very number (`ui/phone-search-places.md`); the two negations ask that neither matches. Fewer than seven digits and the size comparisons work as typed.
- Symptom: "+90 532 000 00 01" missed an order whose phone is stored as "0532 000 00 01".

## How is a saved Card Number value shown and saved again?
- A saved filter's value is shown to a person as the person may see it (`pg_card_number_for_user()`), and the report compares the value it shows. `includes/fn/order_report_saved_filters.php`, loaded by the screen alone.
- A row whose value stands for a saved one carries the hidden field `filter_<n>_kept` with the saved filter's id. A save that finds the value as shown keeps the saved one; a typed value replaces it. The mark goes on through a save that came back with an error.
- A new place that writes a filter's value passes it through `pg_order_report_filter_value_shown()`.

## How do Product Name and the Shipping fields filter?
- The screen joins `order_items` / `ship_tos` and groups by `orders.id`, so a comparison keeps an order when one of its lines or recipients matches.
- "Does not contain" and "is not equal to" keep it only when none matches: `pg_order_report_filter_sql()` writes `NOT EXISTS` over the order's own joined rows. Row by row, "Product Name does not contain X" listed an order holding X through its other product (PR #10381).
- An order with no line or recipient is read as one empty row in both forms, so "Shipping State is not equal to (empty)" still leaves an order with no recipient out.
- The cart picking (`$sql_picked_carts`) reads the same WHERE (`order-report-screen.md`).

Tests: `tests/order_card_number_filter_test.php`, `tests/order_report_filters_test.php`.
