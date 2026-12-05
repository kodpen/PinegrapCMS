---
name: orders-list-exact-country
description: The orders list's exact country (billing_country_code) that the sales map links open, beside the free-text Country filter
module: order_list
---

## How does a link open one exact country on the orders list?
- `view_orders.php?billing_country=<stored name>&billing_country_code=<ISO code>` (with `advanced_filters=true`). The Country field shows the name; the list keeps only orders whose `billing_country` is the code or a stored spelling that resolves to it (`pg_order_billing_country_exact_sql()`, `pg_order_country_spellings()`, resolved by `pg_sales_map_country_code()`).
- Sent by the Sales map card (dashboard v2) and widget 1 for every country and province link (`pg_sales_map_orders_url()`'s `$country_code`). Before #13388 the link sent the name only and Niger listed Nigeria's orders too.

## Does the exact country take orders saved with no country?
- Yes, those the Sales map credits to it: an empty `billing_country` whose `billing_state` is a province of that country's region map (`pg_sales_map_country_code('', $state)`). They are matched by their state (`pg_order_country_empty_states()`, `pg_order_billing_country_exact_where()`), never every order without a country. Before #13455 a TR province link listed fewer orders than the card counted.

## When is the exact country dropped?
- `pg_order_country_exact_code()` keeps the code only while the Country field still names that country (any case). Editing the field to other text, or Clear (which sends it empty), gives the free-text filter back.

## Does the free-text Country filter change?
- No. Typed text still matches part of a code, of `countries.name` or of the shown name (`orders-list-bulk-actions.md`); only a request with `billing_country_code` is exact. The Shipping Country filter has no exact form.
