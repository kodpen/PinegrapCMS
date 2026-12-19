---
name: dashboard-v2-shop-cards
description: The new dashboard's shop cards (shop, salesmap, ops, orders, offers, fx): where each reads its data, the widget queries they share, money as plain text, the map drawing
---

## Where does each shop card read from? (#4881)
- `shop` (Ecommerce summary): one query sums the period, the window it is compared with (the period before or the same days a year ago) and the last seven days (`pg_dashboard_v2_shop_windows()`), over orders `complete` or `exported` as widget 3 counts; best sellers are widget 3's `pg_dashboard_best_sellers()` since the period start.
- `shop`'s "See all" (`pg_dashboard_v2_shop_url()`): the ready report sales over time with the card's days for whoever may open the order reports, else the orders list for the `shop` gate, else none (`commerce/order-report-ready-strip.md`, #8724).
- `salesmap`: `pg_sales_map_collect()` (widget 1's one query), the `d30` period only. The home country's regions shaded in the quantile steps of `pg_sales_map_steps()` when a map of it ships (`assets/maps/`), else the world map (`dashboard-v2-salesmap-world.md`). "See all": the ready report sales by region (`commerce/order-report-ready-reports.md`, #8691).
- `orders`: `pg_dashboard_recent_orders(3)`, moved out of widget 8 (which calls it with 50). Cancelled, shipped, not shipped are written out beside their tone.
- `offers`: `pg_dashboard_offer_lists()`, moved out of widget 15: running offers, the ones ending within a week first.
- `fx`: `pg_dashboard_currencies()`, moved out of widget 16, plus the `currency_rates` history for the seven-day line; a day without a rate takes the last earlier one, as an invoice would.

## Why is money decoded?
- `BASE_CURRENCY_SYMBOL` is an HTML entity (`&#8378;`); card texts are written with `textContent`, so `pg_dashboard_v2_money()` (`run.php`) decodes it. `prepare_amount()` returns that HTML: the pipeline's orders note read "Ortalama &#8378;4.180,80" on dev until it called `pg_dashboard_v2_money()`; `tests/dashboard_v2_shop_test.php` keeps `prepare_amount(` out of every card file (#6359).

## How is the map drawn?
- `pg_dash_cards_shop.js` fetches the map file once a page and copies only path ids and shapes into a fresh SVG (`role="img"`, labelled; the label and country rows name countries in the panel language through `pg_geo_country_name()` / `pg_geo_country_label()`, links keep the stored name); a region with sales gets `data-step` 1-4, coloured from the card colour; the legend repeats the steps. Region figures are also in the rows, so the colours never carry them alone.
- Every region names itself in the figure box (`pgDash.chartTips`: one tab stop, arrows step, Enter opens, a ring path outlines it). `places` holds the regions that sold, by sales (name, money · orders, best cities; lines split by `\n`, the box is `pre-line`), then the rest of the map's names table with "No sales". With the `shop` gate a region that sold is an SVG link (`tabindex=-1`) and its row a link, both `pg_sales_map_orders_url()` as on widget 1. (#6661).

## How does the Operations Desk card read widget 9? (#5031)
- `ops` draws three lanes, To ship, To refund, Out of stock: a count, a line under it, at most three rows (`PG_DASHBOARD_V2_OPS_ROWS`), a "more" link to the filtered list. An empty lane has no line under its count (it read "Nothing owed" over "No refunds are waiting.", #12590); "N running low" and "Not selling" stay.
- Counts are widget 9's helpers (`pg_dashboard_ops_shipping_summary()`, `pg_dashboard_ops_refund_summary()`, `pg_dashboard_ops_stock_counts()`), shared with the Next up card. Rows are the lane queries moved out of widget 9: `pg_dashboard_ops_shipments($limit)`, `pg_dashboard_ops_refund_list($limit)`, `pg_dashboard_ops_out_of_stock_list($limit)`; the widget calls them with 11, 10 and 8.
- The lanes follow the widget's gates: no ship lane without shipping, no refund lane before `orders.refund_status` exists. A row or a count waiting over two days is `bad` (widget 9's red); a refund waits from its cancellation (`dashboard-operations-desk-hunt.md`).
