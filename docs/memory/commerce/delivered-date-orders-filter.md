---
name: delivered-date-orders-filter
description: All Orders advanced filters' Date Type "Delivered Date" (orders with a parcel delivered in the period) and the dashboard Pipeline card's Delivered box that opens it with the same count
module: order_list
---

## What does "Delivered Date" list?
- An option of the Date Type select (beside Order Date, Ship Date and `orders-without-ship-date.md`) in the Advanced Filters panel's Date Range part of All Orders (`view_orders.php`). It keeps the orders with a numbered parcel (`shipping_tracking_numbers`, `TRIM(number) <> ''`) whose `delivered_at` falls in the period, both ends kept: `pg_order_list_delivered_sql($start, $stop)`.
- The order date does not matter: an order placed before the period and delivered in it is listed. An order with two parcels delivered in it is listed once.
- Offered only once `shipping_tracking_numbers.delivered_at` exists; `pg_order_list_date_type()` reads the session's `date_type` (Order Date with the panel closed, with an unknown value or before the column).

## Why does the Delivered box open it?
- Architect (2026-12-19, agent channel note 39): a number that opens a list shows the same number in that list; the Orders list gains a delivered-date filter and the Delivered box opens Orders with it (option A of the #16695 hunt finding).
- Before, the box counted parcels by `delivered_at` and opened the "Delivered" quick filter over the order date, so it counted parcels the list could not show.

## How do the box and the list stay equal?
- The box (`includes/dashboard/v2/cards/pipeline.php`, `pg_dashboard_v2_pipeline_delivered_sql()`) counts the orders `pg_order_list_delivered_sql()` keeps from the period's first second to the end of its last day, each in the span of its first delivery there (`pg_order_list_delivered_first_sql()`). Never a copy of the condition.
- Its link (`pg_dashboard_v2_pipeline_delivered_url()`): `reset=true`, `status=any`, `type=any`, `advanced_filters=true`, `date_type=delivered_date` and the period; no quick filter, which would drop an order not delivered at every address.
- Test: `test_order_list_delivered_date_filter_matches_the_delivered_box` in `tests/order_list_quick_test.php` runs both on SQLite over the same parcels.

Related: docs/memory/commerce/orders-list-quick-filters.md, docs/memory/ui/dashboard-v2-pipeline-card.md, docs/memory/ui/order-filter-names.md
