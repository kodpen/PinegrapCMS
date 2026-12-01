---
name: bug-hunt-areas-stock-planning
description: The second bug hunt of Stock Planning (2026-12-01, #12709): the screen, the API reader, the night job script and the record's unit count; four faults fixed, one issue opened, what was read clean
---

## Which area was hunted?
- `stock-planning` (`bug-hunt-areas-13.md`): `erp_stock_plan.php`, `erp_stock_plan_job.php`, `includes/erp/api_stock_plan.php` and the parts of `includes/erp/stock_plan.php` they use. The first hunt (#12544) read the record and the forecast and fixed the days-left cap and the open-orders read.

## What did #12709 fix?
- A bundle's components on a manual sales invoice were lost from the record when an order line had the same id: the order and invoice component maps were joined with `+`, which keeps one key. `erp_stock_plan_part_ids()` reads each map on its own.
- A supplier with more than 200 products to order (`ERP_MANUAL_MAX_LINES`) got one press whose form kept the first 200 lines. `erp_stock_plan_supplier_orders()` now returns a list, one press per 200 products.
- Sorting by Runs out or Order by put every product without a day first (the list sorts an empty value first). `erp_stock_plan_day_sort_value()` sorts an unknown day last.

- In Turkish the Order by column read "Sırala" (Sort) and the State column and filter "Eyalet/İl" (province): shared keys of other screens. Now "Order by date" and "Status".

## Which issue did it open?
- #12713: dead stock counted from the history start for a product that never sold and counted days at stock 0, so a new or just restocked product was dead stock; fixed in PR #12757 (`erp/erp-stock-plan-dead-stock.md`).

## What was read clean?
- The job script's gate, lock and results; the API's filters, paging and fields; the screen's filters, counts, dead stock value and read-only gate; the settings parse and refusals; the night pass's marks and rebuild cursor.

## What was not run?
- No real orders: the record's count is pinned by unit tests. The screen was opened on a sandbox with seeded plan rows (light, dark, 1440 and 390 px); the list's fixed-height scroll box on a phone is the shared list table's, as on Minimum stock.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/erp/erp-stock-planning.md, docs/memory/erp/erp-stock-plan-screen.md
