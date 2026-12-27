---
name: orders-filters-one-module
description: The Orders list's filters as SQL live in one module (includes/fn/order_page_list.php) that the figures, the list and the exports read; what the filter array holds and its traps
module: order_page_list
---

## Where are the filters of Commerce > Orders?
- `pg_order_page_list_filter($state, $user)` in `includes/fn/order_page_list.php`; `$state` is `$_SESSION['software']['ecommerce']['view_orders']`. `view_orders.php` calls it once and its figures, its list and its exports use the answer.
- A new filter goes there, never into `view_orders.php`: a filter written on the screen would be missed by a reader outside it.
- The advanced text boxes are a table of name => column (`pg_order_page_list_advanced()`); one more box is one more row.

## What does the Card Number box compare?
- The number as the screen shows it to that person: `pg_order_card_number_sql($user)` (`includes/fn/order_card_data.php`), the column for whoever may see card data, else its masked form, so an order is found by the last four digits. The exports, the figures and a whole-range choice read the same filter.
- An encrypted number is not read in SQL: nobody finds it by its digits; masked, it only says that there is a number.

## What does it answer?
- `where`: the period, the product and the advanced filters. `where_period` / `where_previous_period`: the period alone, for the change against the period before.
- `status`, `type`: ready `AND …` text. `type` also carries the profit and the quick filter; `type_only` and `type_rest` take it apart for the count of what the filters hide, `type_without_quick` is for the quick filters' own counts.
- `joins`: one text for each table a filter needs, '' when not needed. `order_items` and `ship_tos` repeat an order, so a reader takes the orders distinct.

## Which currency do the exports name?
- `currency_code` is the currency the amounts are in (`pg_order_amount_currency()`: `orders.charged_currency`, else the base), never `orders.currency_code`, which is what the visitor was shown (#17984).
- With several currencies off the column is written only when an exported order is in another currency (a market's), so a single-currency shop's file keeps its columns.

## What are the traps?
- An unknown value of a choice is no filter, or the default (placed orders) for the status: it never reaches the SQL.
- `payment_method` '' is a real choice (orders without a method); 'any' or no value is no filter. The same for `address_type`.
- The ship date as Date Type needs the `ship_tos` join with no shipping filter set.

Related: docs/memory/commerce/orders-list-columns.md, docs/memory/commerce/delivered-date-orders-filter.md
