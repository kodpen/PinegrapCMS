---
name: erp-efatura-threshold
description: The e-Fatura threshold warning (includes/erp/efatura_threshold.php): sales without VAT, last year weighed until 1 July, the daily cache, the System Status tile.
---

## What does it warn about?
- A seller in Turkey outside e-Fatura must join it from 1 July of the year after its gross sales reached a threshold: 500 Bin TL for sales over the internet, 3 Milyon TL for all sales (2026 amounts). The store keeps both as settings so a new year's amounts need no release (PR #1773). What counts and the daily cache are owner decisions (`workflow/decisions-made.md`).

## Where are the thresholds kept?
- Two settings in minor units, 0 is off: `erp-efatura-threshold-settings.md`.

## What counts as a sale?
- `erp_efatura_threshold_sales($year)`: orders with `erp_order_billable_statuses()` and `order_date` in the calendar year (site time zone), `erp_efatura_threshold_sale_sql()` per order: the whole sale without VAT, `total` + gift card part − `orders.tax`. Internet: every type but `local` (marketplace included). All: counter sales too. ERP invoices without an order are not counted.
- Base units at the order's own rate (`pg_order_base_sql_build()`): an order charged in a market's or marketplace's currency counted its foreign figure as base before the hunt PR of 2026-12-05.
- Without VAT because the rule's gross sales (brüt satış hasılatı) carry none: with VAT a store at 2.6 Milyon TL before 20 % VAT read "reached" against 3 Milyon TL (#13547). Architect (2026-12-05): sum without VAT; #1773 named only which orders count and the cache.
- `orders.tax` is INT UNSIGNED NULL: COALESCE to 0 and CAST to SIGNED. It is in the charged currency, so it comes off inside the base conversion.
- The gift card part is `pg_order_gift_card_redeemed_sql()` (what the cards gave, `commerce/gift-card-part-owed.md`), not `gift_card_discount`, which kept a failed redemption's amount; CAST to SIGNED so a negative total is no out-of-range error under strict SQL.

## How is it weighed?
- `erp_efatura_threshold_rows()` (pure, `tests/erp_efatura_threshold_test.php`): reached at the threshold itself, near from 80 % (`ERP_EFATURA_THRESHOLD_NEAR`), share cut down to whole percent, deadline `Y+1-07-01`, each row carries its `year`. `erp_efatura_threshold_worst()` picks the tile's state.

## Which years are weighed?
- `erp_efatura_threshold_years($today)`: before 1 July of year Y also Y−1, from 1 July only Y. `erp_efatura_threshold_day_rows()` (pure, tested on 31 December, 1 January, 30 June, 1 July): Y−1 keeps only its reached rows (deadline 1 July Y), Y shows near and reached as before; the earlier year comes first.
- Why: the tile disappeared on 1 January, in the half year the store had to act (#13546). Architect (2026-12-05): a threshold reached last year stays red until its deadline; one only near in a finished year shows nothing.

## Where is it shown, and how often is it read?
- System Status tile "e-Fatura Threshold" (actions column, not scored), only with the ERP on, `erp_turkish_features()` and a threshold near or reached: yellow "Near", red "From <deadline>" (the first deadline: last year's before this year's), one detail row per threshold and year.
- A last-year row reads "All sales in <year>: … of …, e-Fatura from <date>"; with rows of two years this year's rows name their year too. A red tile of last year's says "Last year's sales reached an e-Fatura threshold".
- No scheduled job: `erp_efatura_threshold_report()` keeps each weighed year's sums in `data/temp/erp_efatura_threshold_net.json` for a day, so the orders are read at most once a day per year, when the status is built. `erp_efatura_threshold_cache_fresh()` also reads a finished year again when its sums were read before it ended (31 December's sums on 1 January). A failed read is not cached. The old `erp_efatura_threshold.json` held sums with VAT and is never read.

Related: docs/memory/erp/erp-auto-invoice.md, docs/memory/erp/erp-efatura-threshold-settings.md
