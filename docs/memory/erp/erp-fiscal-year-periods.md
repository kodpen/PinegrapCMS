---
name: erp-fiscal-year-periods
description: Which ERP periods follow the firm's fiscal year (report years, cash flow, letter and late fee start, assistants), what stays on the calendar year, and what an old link of a year shows
---

## Which periods follow "Fiscal year starts on"?
- The year choice of Profit and loss, Profitability and the expense list; "This year" and "Last year" of Cash flow (`erp_cashflow_quick_ranges()`); the name of a pack or report that covers one whole fiscal year.
- The start the reconciliation letter and the late payment fee propose when none is given, on the screens and over the API: the first day of the fiscal year the as-of day is in. A start that is typed or sent is used as it is.
- `this_year` and `last_year` of the assistants' `profit`, `cash_flow` and `aging` reports (`ws_report_ai_year_start()`).
- A firm on 1 January sees the same days, names and links as before. "Today" is the firm's time zone.

## What keeps the calendar year?
- The VAT report, a tax period: its months, quarters and calendar years stay. It hands `ERP_FISCAL_YEAR_DEFAULT` to `erp_profit_period()`. The assistants' `vat` and the site's own reports (sales, visitors) too: they are not the books.
- Quarters are calendar quarters in every report; the value in a link stays `2026-Q3`.
- The `year` filter of `erp_files_list()` and `erp_files_expense_list()`: no caller passes one (2026-12-24).
- `tests/erp_fiscal_year_places_test.php` lists them under `calendar`.

## Why does a quarter show its months for some firms?
- "Q3" is January to March to a firm whose year starts in July. So where the year does not start on 1 January, the choice and the period's title name the months, "Jul – Sep 2026" (`erp_profit_quarter_months()`), the VAT report included; a firm on 1 January keeps "2026 / Q3". Coordinator (2026-12-24).

## How is a year written in a link?
- `erp_fiscal_year_key()`: from 1 January `year=2026`, from any other day the first day of the year, `year=2026-04-06`; the expense list writes `period=year-2026-04-06`. A value always means the same twelve months.
- After the day is changed, an old link opens the months it named as two dates ("From - to"), never the new year under the old name.

## How is a year named?
- "Year 2026" for the calendar year, "Year 2026-27" for a fiscal year that spans two (`erp_fiscal_year()`).

Related: docs/memory/erp/erp-fiscal-year-setting.md, docs/memory/erp/erp-profit-report.md, docs/memory/erp/erp-cashflow-report.md
