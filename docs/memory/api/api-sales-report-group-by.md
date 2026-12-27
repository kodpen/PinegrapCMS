---
name: api-sales-report-group-by
description: GET /reports/sales with group_by: sales by offer, payment method, country, currency, status or source on the Order Report's levels; one row a currency, the rest row, read_report's by
module: order_report
---

## What does group_by answer?
- `GET /reports/sales?group_by=…` adds the whole window up by one level instead of by day or month: `groups` holds the rows, `periods` is empty and `interval` null. Without it the answer is as before, `groups` empty.
- Values: offer, offer_code (as typed), referral_source, payment_method, country and region (billing), currency (the one the customer shopped in), status, utm_source, utm_medium, utm_campaign, utm_term, utm_content.
- No level names a person or a card (names, e-mail, phone, IP address, cardholder, card number): the values are an enum, and the test holds the list.

## Why are the figures the Order Report's?
- `api_reports_sales_levels()` maps a value to the report's own levels; the column is `pg_order_report_level_column()` and the name `pg_order_report_level_name()`, which the screen's `get_summarize_by_column()` and `update_summarize_by_name()` call too. region is billing country, then state, as "Sales by region".
- The database adds up by the exact stored value; `pg_order_report_group_keys()` then joins spellings that differ by case, as the screen does. Grouping by the collation would have put Çorum and Corum in one row.
- An order of two offers stands under both (`pg_order_report_offer_marks_sql()`), so the offers' rows can add up to more than `totals`, which counts each order once.

## Why one row a currency?
- Architect (2026-12-24): amounts of two currencies are never added. A row's figures are in its `currency`, the one the orders were charged in; a group sold in EUR and SEK is two rows.
- `base_total` and `base_net_sales` give a row in the base currency at each order's own rate: a group's rows added up there are the Order Report's Total and Net sales. `totals` is in the base currency too, as without group_by.
- The currency level is `orders.currency_code` (what the customer shopped in), `currency` is `orders.charged_currency`: they differ in a shop that only shows prices in another currency.

## What is the rest row?
- `limit` (1 to 250, 50 when left out) counts groups with a value, largest `base_total` first, or most orders first with `sort=orders`; a group's currencies are never split by it. What is left comes as one row a currency with `rest` true and `group` null, `groups_left_out` says how many groups are in it. In the offer rest an order of two offers left out counts once.
- The orders without a value have `group` null too, with `rest` false and the screen's name ("[Not Specified]", "None", "No offer applied"). They always come, after the groups and outside the limit. A known country without a state is a region of its own: `group` '' and the country's name.

## What does Pinegrap AI read?
- `read_report` of sales takes the same values in `by` (12 groups, the main figures only, so that three currencies stay under the tool answer's 12,000 characters).

## Which carts does it count?
- `status=incomplete`: groups and totals read one WHERE (`api_reports_sales_where()`), which leaves out an incomplete order without a line, as the Orders list does (docs/memory/commerce/cart-without-lines.md), so the groups add up to the total.

## What does it cost?
- 20,000 orders, eight countries, three currencies (sandbox, #19973): 270 to 400 ms, 2 to 4 queries more than the 35 of the report by month; the count does not grow with the groups.

Tests: `tests/api_sales_grouped_test.php`.

Related: docs/memory/api/api-sales-report-periods.md, docs/memory/commerce/order-report-by-offer.md, docs/memory/commerce/order-currency-base-sums.md
