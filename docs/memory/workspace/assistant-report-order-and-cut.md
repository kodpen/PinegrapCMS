---
name: assistant-report-order-and-cut
description: read_report's products_sold (best sellers by units or revenue, from orders), order (what a list is ranked by), and the sentences that tell a cut list and uninvoiced orders
---

## Which report answers "best selling products"?
- `products_sold` of `read_report`: the orders completed or exported in the period, by order date, by units (default) or by revenue without tax. It needs no ERP, opens with `orders:read` and carries no cost and no profit.
- It counts as the dashboard's best sellers do (`pg_dashboard_best_sellers()`): no gift cards, no goods sent again, and what an exchange took back is off on the exchange's day (`commerce/order-exchange-revenue.md`); other refunds and returns are not taken off. A tie is broken by revenue, then by product id, so the dashboard may show other products of the same units.
- `profit` counts sales invoices less returns: its products are what was invoiced, not what was sold. Its about and its note say so.
- Before (#21925): only `profit` listed products, 20 of them by profit, so a question about units was answered from the wrong 20 and from invoiced orders alone.

## How is a list put in another order?
- `order` of the tool, checked by `ws_report_ai_order()` against `ws_report_ai_orders()`: products_sold units|revenue, profit profit|revenue|units, sales with `by` total|orders, visitors visits|page_views|forms|orders|order_total, search clicks|impressions, vitals lcp|inp|cls|views, not_found hits|last_seen|first_seen. A wrong word is answered with the choices.
- It becomes the route's `sort`, applied before the cut: in the database for visitors, search and products_sold, over the whole result in PHP for profit and grouped sales, which are added up there. A cut list is never sorted again.
- A person without the profit right gets `products_sold` alone: `order: units` opens nothing `profit` does not open by itself.

## How is a cut list told?
- `note` begins with the sentences, before `figures`: "20 of 41 products are listed, ranked by units over all of them; the other 21 are not in this answer." Where the route gives no total, the tool reads one row more than it lists and says that there are more.
- The note also says not to rank the rows by another figure but to read again with `order`. Rows level with the last one listed are told (`tied_after_the_list`).
- profit and vat: uninvoiced orders are a sentence with their number and money (`ws_report_ai_uninvoiced_told()`), not only `included: false`.

## What does products_sold cost?
- 50,000 orders, 150,000 lines, 5,000 products (sandbox, MariaDB 10.11, #21925): a month 0.10 s, a year 1.1 s, two queries (two more where exchanges took goods back), by units and by revenue alike; the answer is about 2,300 characters. The month is found by the index on `order_date`.

Tests: `tests/workspace_ai_report_lists_test.php`.

Related: docs/memory/workspace/workspace-ai-read-report.md, docs/memory/api/api-sales-report-group-by.md, docs/memory/erp/erp-profit-report-rows.md
