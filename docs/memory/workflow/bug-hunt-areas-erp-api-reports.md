---
name: bug-hunt-areas-erp-api-reports
description: The bug hunt of the ERP reports through the API (2026-12-10): profit, cash flow, cash forecast, late fee and dashboard routes; what it fixed and read clean
---

## Which area was hunted?
- `includes/erp/api_reports.php`: `GET /erp/reports/profit`, `/erp/reports/cashflow`, `/erp/reports/cash-forecast`, `/erp/accounts/{id}/late-fee`, `POST /erp/accounts/{id}/late-fee-invoice` and `GET /erp/dashboard`, against the screens' functions.

Related: docs/memory/workflow/bug-hunt.md, docs/memory/erp/erp-api-seam.md
