---
name: bug-hunt-areas-stock-planning
description: The second bug hunt of Stock Planning (2026-12-01): the screen, the API reader, the night job script and the screen's reads; what it fixed and read clean
---

## Which area was hunted?
- `stock-planning` (`bug-hunt-areas-13.md`): `erp_stock_plan.php`, `erp_stock_plan_job.php`, `includes/erp/api_stock_plan.php` and the reads of `includes/erp/stock_plan.php` they use. The first hunt (#12544) read the record and the forecast.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/erp/erp-stock-planning.md
