---
name: erp-api-reports-hunt
description: The bug hunt of the ERP reports through the API (2026-12-10): profit, cash flow, cash forecast, late fee and dashboard routes; what it fixed, read clean and left
---

## Which area was hunted?
- `includes/erp/api_reports.php`: `GET /erp/reports/profit`, `/erp/reports/cashflow`, `/erp/reports/cash-forecast`, `/erp/accounts/{id}/late-fee`, `POST /erp/accounts/{id}/late-fee-invoice` and `GET /erp/dashboard`, against the functions their screens read (`profit.php`, `cashflow.php`, `cash_forecast.php`, `late_fee.php`, `erp_dashboard.php`). Tests: `tests/erp_api_reports_hunt_test.php`.

## What did the hunt fix?
- A profit, VAT or profitability period in a year the report does not reach (before 1970, after 2100) answered 200 with this month's figures: `erp_profit_period()` falls back to this month with an error, which `erp_api_report_period()` ignored. It is a 422 on `month`, `from` or `to` now.
- The cash flow's 1100-day limit counted seconds over 86400, a day short across a daylight saving change: 1101 days passed and `erp_cashflow_options()` then cut the start date in silence. `erp_api_cashflow_period()` counts calendar days (`date_diff`), as the screen does.

## What was read clean?
- The scopes and the cash right (cash flow, forecast, the dashboard's `cash` only with `erp_cash:read` and the owner's right), the forecast's horizon and limit, the presenters against their schemas, today's figures from a one-day cash flow, the dashboard cards' functions and their 100-account credit cap, the late fee's period checks (as_of not after today, from not after as_of), the waiting draft answered 200, the dry run stopping after every check and above the write.

## What was left?
- Two late fee invoice calls sent at once (a client retry): the second waits on the account's lock, gets the first one's draft from `erp_late_fee_draft()` and answers 201 with a second "written" log line; nothing is charged twice. A fix needs `late_fee.php` to say whether it wrote, outside this hunt's files: issue #14809.
- The API reads a supplier account's late fee and writes its draft; the panel shows no fee panel on a supplier card. No issue: tried, the fee and its draft are right (`december-walks-left-untried-hunt.md`).

Related: docs/memory/workflow/bug-hunt.md, docs/memory/erp/erp-api-seam.md, docs/memory/erp/erp-cashflow-report.md
