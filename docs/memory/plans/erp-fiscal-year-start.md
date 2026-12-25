---
name: erp-fiscal-year-start
description: Plan (owner 2026-12-24, poll 445): the ERP's fiscal year starts on a day and month the firm sets, 1 January by default; reports, letters and yearly numbers follow it; steps FY1-FY4
priority: 6
---

## What is it for?
- The ERP takes 1 January as the start of the year everywhere: the year choice of Profit and loss (`includes/erp/profit.php`), "This year" of Cash flow (`erp_cashflow.php`), the default start of the reconciliation letter (`reconciliation.php`) and of the late payment fee (`late_fee.php`), and the yearly document number (`numbering.php`, `date('Y')`).
- Many countries start elsewhere: India and Japan 1 April, the United Kingdom 6 April, Australia 1 July; a company in the United States chooses. In India the invoice number starts again with the fiscal year.
- Owner (2026-12-24, poll 445): ""Mali yıl başlangıcı" ayarı, plan olarak".

## What holds for every step?
- One setting, "Fiscal year starts on", a day and a month in the ERP settings: the `config_text` row `erp_fiscal_year_start`, month times 100 plus day; a missing row reads as 101, 1 January, so a running site changes in nothing. No column: `config` is full (`test_innodb_stock_config_row_fits`), a new setting is a `config_text` row.
- 29 February is refused with a sentence. The setting is shown in words ("1 April"), in the site's date order.
- One module answers every question of a year, pure and tested: the fiscal year a date is in, its first and last day, its name. No screen or report counts a year by itself after its step.
- A year's name: the calendar year when it starts on 1 January, else both years ("2026-27").
- Changing the setting renumbers nothing and rewrites no document; it holds from the day it is saved. The period lock and the "Books start on" date (poll 444) are other settings and stay apart.
- What a country's law ties to the calendar year stays there, as that country's rule: the Turkish e-invoice thresholds (`efatura_threshold.php`) and the `gib` number shape.
- Every step runs with the setting at 101 and at 401 in its tests.

## Which steps?
Claimed as `[plan:erp-fiscal-year-start] FY1 — …`. The plan's holder marks lines `free`; a line without the word waits.

- FY1 (M) `free` The `config_text` row with its one reader (no schema step), the module, the field on the ERP settings with its refusals, and a test that lists every place in `includes/erp/` and the `erp_*.php` screens that still writes 1 January or `date('Y')` for a year, so FY2 and FY3 start from a full list.
- FY2 (M) after FY1: the periods. "This year" and "Last year" of Profit and loss, Profitability and Cash flow, the year choice's names, the default start of the reconciliation letter and of the late payment fee (the panel keeps saying which days are left out, #19119), the accountant's yearly packs. A typed date range is untouched.
- FY3 (M) after FY1: the numbers. The `year` shape counts on the fiscal year's row of `erp_document_series` and prints the year the fiscal year began in; `continuous` and `gib` are untouched. "Next invoice number" (poll 430) is for the current fiscal year. Tests first: the day before and the day of the start, a change of the setting in the middle of a year, two documents at once.
- FY4 (S) after all, by the architect: the ERP settings read over the API and MCP give the setting; `erp/erp-fiscal-year.md` written, the report and numbering files given their line, this file deleted.

## What is left out?
- Years of 52 or 53 weeks, and a first year shorter or longer than twelve months beyond what a change of the setting gives.
- Tax periods: the VAT report keeps its months and typed ranges.
- A fiscal year of its own for each firm on one site.

Related: docs/memory/erp/erp-profit-report.md, docs/memory/erp/erp-cashflow-report.md, docs/memory/erp/erp-period-lock.md
