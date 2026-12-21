---
name: workspace-ai-search-shop-records
description: Pinegrap AI's search_records on orders, products and customers (contacts): status, date and total filters, low stock, sorts, the figures each hit carries
---

## Why? (plan pinegrap-ai-dev-trial, PT2)
- On a test site Pinegrap AI could not answer "the biggest orders of a period", "products low in stock" or "a customer's total spent": search_records gave the newest ten by a word. `read_report` gives figures only (rows naming a customer are taken out) and the API's list routes sort only by date or id.

## Which arguments does each kind take?
- `order`: `status` (`complete`, `exported`, `cancelled`; a cart, `incomplete`, is never found), `from`/`to` (the days placed, `order_date`), `min_total`/`max_total` (an amount in the shop's currency, `150` or `150,50`, made minor units with `round()`), `sort` `newest` (default), `oldest`, `total_desc`, `total_asc`.
- `product`: `stock_below` (only products whose stock is counted, `inventory = 1`), `enabled` (true/false), `sort` `name` (default), `stock_asc` (default with `stock_below`), `stock_desc`, `price_asc`, `price_desc`. Never one in the Recycle Bin (`pg_catalog_bin_live_sql()`).
- `contact` (the customer): `from`/`to` bound the orders counted, `sort` `spent_desc` (default) or `orders_desc`. Counted: orders `complete` or `exported` with a `contact_id`, never cancelled.
- An argument of another kind is an error naming the kind's own (`ws_search_ai_shop_filter()`); a `query` word or order number narrows the rows as the plain search does.

## How are totals compared?
- In the shop's base currency: `pg_order_base_sql('o.total', 'o')`, so an order charged in another currency is weighed at its own rate (0 when the rate is unknown). Hits show it with `ws_money_out()`.

## What does a hit carry?
- `tag`, `name`, `about` (from `ws_refs_resolve()`), and: an order `placed` (Y-m-d) and `total`; a product `stock` (or `not counted`) and `price`; a customer `orders` and `spent`. The answer names its order in `sorted` ("total, highest first").

## Who sees what?
- The kind must be readable to Pinegrap AI (`ws_ai_readable_types()`, the API's scope). Rows go through `ws_refs_resolve()` for the asker: a contact outside a user role's contact groups is `known` false and left out; pages of 60 are read up to `WS_SEARCH_AI_RECORDS_SCAN`, at most `WS_SEARCH_AI_RECORDS_MAX` hits. With the shop off the tool says so.

## Tests?
- `tests/workspace_ai_search_tools_test.php`: properties, values, filter errors, the three SQLs, the reach. No run against a database or a model.

Related: workspace-ai-search-messages.md, assistant-screen-list-order.md
