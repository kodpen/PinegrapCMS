---
name: erp-dashboard-counters-hunt
description: Bug hunt of the ERP dashboard's cards and counters and the low stock notice (2026-12-15): the binned products in the Low stock count fixed, what read clean, what was left
---

## What was fixed?
- The Low stock card, the Minimum stock screen's "Low (n)" tab, the stock screen's "Low stock: n product(s)" heading and the API summary's `low_stock` counted products in the catalogue's Recycle Bin, while the Low list leaves them out: the tab read 3 over a list of 2, and "Most short" could name a deleted product. `erp_stock_low_count()` and `erp_stock_low_products()` now add `pg_catalog_bin_live_sql('p')`.
- The low stock bell notice (`erp_alert_low_stock()`) announced binned products too; its query adds the same filter.
- The stock screen's note "n product(s) that track stock have no cost yet; a purchase invoice gives them one." counted binned products, which no purchase invoice can take, so the note never went away: `erp_stock_uncosted_count()` adds `pg_catalog_bin_live_sql('p')` (ERP bug hunt, 2026-12-16).

## What read clean?
- Open quotes and "expiring within 7 days" (today and seven days ahead, open only), waiting and late purchase orders, expenses to pay and past due, accounts over their credit limit (active accounts only), the receivables-by-age bar and its shares, the e-document card's counts.

## What was left?
- The stock plan (`includes/erp/stock_plan.php`, its screen, its API and its bell notice) never leaves binned products out; reported to the coordinator, not fixed here.
